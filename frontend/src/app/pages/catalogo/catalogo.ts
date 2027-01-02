import {
  Component,
  ElementRef,
  Injector,
  OnDestroy,
  OnInit,
  WritableSignal,
  afterNextRender,
  computed,
  effect,
  inject,
  signal,
  viewChild,
} from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { distinctUntilChanged, map } from 'rxjs';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { LibroCard } from '../../components/libro-card/libro-card';
import { Spinner } from '../../components/spinner/spinner';
import { AuthService } from '../../core/auth.service';
import { BusquedaService } from '../../core/busqueda.service';
import { CatalogService } from '../../core/catalog.service';
import {
  CatalogBook,
  CatalogFilters,
  CatalogOption,
  Category,
  Language,
  MapMarker,
} from '../../core/models';
import { Libro } from '../../interfaces/libro';
import { CatalogMap } from './catalog-map/catalog-map';

@Component({
  imports: [HeaderComponent, LibroCard, Footer, Spinner, RouterLink, CatalogMap],
  selector: 'app-catalogo',
  styleUrl: './catalogo.css',
  templateUrl: './catalogo.html',
})
export class CatalogoComponent implements OnInit, OnDestroy {
  private readonly catalogService = inject(CatalogService);
  protected readonly busquedaService = inject(BusquedaService);
  protected readonly auth = inject(AuthService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly injector = inject(Injector);
  private readonly resultados = viewChild.required<ElementRef<HTMLElement>>('resultados');

  // Listas dinámicas del backend
  protected readonly categorias = signal<Category[]>([]);
  protected readonly idiomas = signal<Language[]>([]);

  // Opciones dinámicas ({ code, name }) extraídas directamente de los libros recibidos
  protected readonly estadosDisponibles = signal<CatalogOption[]>([]);
  protected readonly formatosDisponibles = signal<CatalogOption[]>([]);
  protected readonly defectosDisponibles = signal<CatalogOption[]>([]);

  // Filtros y búsqueda (sincronizados con CatalogController.php)
  protected readonly busqueda = signal<string>('');
  protected readonly categoriasActivas = signal<Set<string>>(new Set());
  protected readonly estadoMinimoActivo = signal<string>('');
  protected readonly idiomasActivos = signal<Set<string>>(new Set());
  protected readonly formatosActivos = signal<Set<string>>(new Set());
  protected readonly defectosExcluidos = signal<Set<string>>(new Set());
  protected readonly soloDonacion = signal<boolean>(false);
  protected readonly paginaActual = signal<number>(1);

  // Checkboxes de estado de defectos (ambos desmarcados por defecto = muestra todos)
  protected readonly filtroConDefectos = signal<boolean>(false);
  protected readonly filtroSinDefectos = signal<boolean>(false);

  // Resultados y metadatos de paginación del backend
  protected readonly libros = signal<Libro[]>([]);
  protected readonly totalResultados = signal<number>(0);
  protected readonly totalPaginas = signal<number>(1);
  protected readonly cargando = signal<boolean>(true);

  protected readonly vista = signal<'lista' | 'mapa'>('lista');
  /** null mientras se cargan. */
  protected readonly marcadores = signal<MapMarker[] | null>(null);
  protected readonly errorMapa = signal<boolean>(false);

  private readonly filtros = computed<CatalogFilters>(() => ({
    category: Array.from(this.categoriasActivas()),
    language: Array.from(this.idiomasActivos()),
    min_condition: this.estadoMinimoActivo() || undefined,
    binding_type: Array.from(this.formatosActivos()),
    exclude_defects: Array.from(this.defectosExcluidos()),
    is_donation: this.soloDonacion() || undefined,
    has_defects:
      this.filtroConDefectos() === this.filtroSinDefectos() ? undefined : this.filtroConDefectos(),
    max_distance: this.distanciaMaxima() ?? undefined,
  }));

  protected readonly paginasDisponibles = computed(() =>
    Array.from({ length: this.totalPaginas() }, (_, i) => i + 1),
  );

  protected readonly skeletons = Array.from({ length: 8 }, (_, i) => i);
  protected readonly filtrosAbiertos = signal<boolean>(false);

  protected readonly tieneUbicacion = computed(() => {
    const u = this.auth.user();
    return !!(u?.location?.latitude && u?.location?.longitude);
  });

  protected readonly distanciaSlider = signal<number>(0);
  protected readonly distanciaMaxima = signal<number | null>(null);

  protected actualizarSlider(event: Event): void {
    const val = Number((event.target as HTMLInputElement).value);
    this.distanciaSlider.set(val);
  }

  protected aplicarDistancia(event: Event): void {
    const val = Number((event.target as HTMLInputElement).value);
    this.distanciaSlider.set(val);
    this.cargando.set(true);
    this.distanciaMaxima.set(val > 0 ? val : null);
    this.paginaActual.set(1);
  }

  constructor() {
    effect((onCleanup) => {
      const filtros = this.filtros();
      // Las sugerencias del buscador cuentan con los mismos filtros que la lista
      this.busquedaService.filtros.set(filtros);

      const peticion = this.catalogService
        .getBooks({ ...filtros, page: this.paginaActual(), q: this.busqueda() || undefined })
        .subscribe({
          next: (res) => {
            this.libros.set(
              res.data.map((b: CatalogBook) => ({
                id: b.id,
                titulo: b.title,
                genero: b.categories?.map((c) => c.name).join(', ') || '',
                portada: b.cover_image_url ?? b.cover_url ?? b.photos?.[0]?.url ?? null,
                autor: b.author,
                estado: b.condition?.name,
                esDonacion: b.is_donation,
                distanciaKm: b.distance_km,
              })),
            );
            this.totalResultados.set(res.meta.total);
            this.totalPaginas.set(Math.max(1, res.meta.last_page));
            this.acumularOpcionesFiltro(res.data);
            this.cargando.set(false);
            this.busquedaService.buscando.set(false);
          },
          error: () => {
            this.cargando.set(false);
            this.busquedaService.buscando.set(false);
          },
        });

      onCleanup(() => peticion.unsubscribe());
    });

    effect((onCleanup) => {
      if (this.vista() !== 'mapa') return;

      this.marcadores.set(null);
      this.errorMapa.set(false);
      const peticion = this.catalogService
        .getMarkers({ ...this.filtros(), q: this.busqueda() || undefined })
        .subscribe({
          next: (marcadores) => this.marcadores.set(marcadores),
          error: () => this.errorMapa.set(true),
        });

      onCleanup(() => peticion.unsubscribe());
    });
  }

  ngOnInit(): void {
    window.scrollTo({ top: 0, behavior: 'instant' });
    this.catalogService.getCategories().subscribe({
      next: (res) => this.categorias.set(res.data),
    });

    this.catalogService.getLanguages().subscribe({
      next: (res) => this.idiomas.set(res.data),
    });

    this.route.queryParamMap.subscribe((params) => {
      this.cargando.set(true);
      this.busqueda.set(params.get('q') ?? '');
      this.paginaActual.set(1);
    });

    // Solo cuando cambia en la URL: una búsqueda nueva no debe quitar las categorías marcadas
    this.route.queryParamMap
      .pipe(
        map((params) => params.get('category')),
        distinctUntilChanged(),
      )
      .subscribe((cat) => {
        if (cat) this.categoriasActivas.set(new Set([cat]));
      });
  }

  ngOnDestroy(): void {
    // Por si se sale del catálogo con una búsqueda a medias
    this.busquedaService.buscando.set(false);
    this.busquedaService.filtros.set({});
  }

  private acumularOpcionesFiltro(books: CatalogBook[]): void {
    this.estadosDisponibles.update((prev) =>
      this.unicosPorCodigo([
        ...prev,
        ...books.map((b) => b.condition).filter((c): c is CatalogOption => !!c),
      ]),
    );
    this.formatosDisponibles.update((prev) =>
      this.unicosPorCodigo([
        ...prev,
        ...books.map((b) => b.binding_type).filter((f): f is CatalogOption => !!f),
      ]),
    );
    this.defectosDisponibles.update((prev) =>
      this.unicosPorCodigo([...prev, ...books.flatMap((b) => b.defects ?? [])]),
    );
  }

  private unicosPorCodigo(items: CatalogOption[]): CatalogOption[] {
    const mapa = new Map<string, CatalogOption>();
    for (const item of items) {
      mapa.set(item.code, item);
    }
    return Array.from(mapa.values());
  }

  protected cambiarPagina(pagina: number): void {
    if (pagina < 1 || pagina > this.totalPaginas()) return;
    this.cargando.set(true);
    this.paginaActual.set(pagina);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  protected quitarCategorias(): void {
    this.cargando.set(true);
    this.categoriasActivas.set(new Set());
    this.paginaActual.set(1);
  }

  protected toggleOpcion(opciones: WritableSignal<Set<string>>, code: string): void {
    this.cargando.set(true);
    opciones.update((prev) => {
      const next = new Set(prev);
      next.has(code) ? next.delete(code) : next.add(code);
      return next;
    });
    this.paginaActual.set(1);
  }

  protected toggleRadio(sig: ReturnType<typeof signal<string>>, code: string): void {
    this.cargando.set(true);
    sig.update((actual) => (actual === code ? '' : code));
    this.paginaActual.set(1);
  }

  protected toggleDonacion(): void {
    this.cargando.set(true);
    this.soloDonacion.update((v) => !v);
    this.paginaActual.set(1);
  }

  protected toggleConDefectos(): void {
    this.cargando.set(true);
    this.filtroConDefectos.update((v) => !v);
    this.paginaActual.set(1);
  }

  protected toggleSinDefectos(): void {
    this.cargando.set(true);
    this.filtroSinDefectos.update((v) => !v);
    this.paginaActual.set(1);
  }

  protected seleccionarDistancia(km: number | null): void {
    this.cargando.set(true);
    this.distanciaMaxima.update((actual) => (actual === km ? null : km));
    this.paginaActual.set(1);
  }

  /** Solo en móvil: cierra los filtros y, ya sin ellos en la página, sube al principio de los libros. */
  protected verResultados(): void {
    this.filtrosAbiertos.set(false);
    afterNextRender(() => this.resultados().nativeElement.scrollIntoView(), {
      injector: this.injector,
    });
  }

  protected limpiarFiltros(): void {
    this.cargando.set(true);
    this.categoriasActivas.set(new Set());
    this.estadoMinimoActivo.set('');
    this.idiomasActivos.set(new Set());
    this.formatosActivos.set(new Set());
    this.filtroConDefectos.set(false);
    this.filtroSinDefectos.set(false);
    this.defectosExcluidos.set(new Set());
    this.soloDonacion.set(false);
    this.distanciaMaxima.set(null);
    this.distanciaSlider.set(0);
    this.distanciaMaxima.set(null);
    this.paginaActual.set(1);
    if (this.busqueda() || this.route.snapshot.queryParamMap.has('category')) {
      this.router.navigate([], {
        queryParams: { q: null, category: null },
        queryParamsHandling: 'merge',
      });
    }
  }
}
