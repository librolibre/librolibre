import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { ActivatedRoute } from '@angular/router';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { LibroCard } from '../../components/libro-card/libro-card';
import { CatalogService } from '../../core/catalog.service';
import { CatalogBook, Category, Language } from '../../core/models';
import { Libro } from '../../interfaces/libro';

interface LibroCatalogo extends Libro {
  categoryCodes: string[];
  condition?: string;
  language?: string;
  binding_type?: string;
  defects?: string[];
}

@Component({
  imports: [HeaderComponent, LibroCard, Footer],
  selector: 'app-catalogo',
  styleUrl: './catalogo.css',
  templateUrl: './catalogo.html',
})
export class CatalogoComponent implements OnInit {
  private readonly catalogService = inject(CatalogService);
  private readonly route = inject(ActivatedRoute);

  // Listas traídas directamente de GET /categories y GET /languages
  protected readonly categorias = signal<Category[]>([]);
  protected readonly idiomas = signal<Language[]>([]);

  // Filtros seleccionados
  protected readonly categoriaActiva = signal<string>('');
  protected readonly estadosActivos = signal<Set<string>>(new Set());
  protected readonly idiomaActivo = signal<string>('');
  protected readonly formatoActivo = signal<string>('');
  protected readonly defectoActivo = signal<string>('');

  // Paginación
  protected readonly paginaActual = signal(1);
  protected readonly porPagina = 10;

  private readonly todosLosLibros = signal<LibroCatalogo[]>([]);
  protected readonly cargando = signal(true);

  // Valores únicos extraídos directamente de los libros recibidos de GET /catalog
  protected readonly estadosDisponibles = computed(() =>
    Array.from(
      new Set(
        this.todosLosLibros()
          .map((l) => l.condition)
          .filter((c): c is string => !!c),
      ),
    ),
  );

  protected readonly formatosDisponibles = computed(() =>
    Array.from(
      new Set(
        this.todosLosLibros()
          .map((l) => l.binding_type)
          .filter((f): f is string => !!f),
      ),
    ),
  );

  protected readonly defectosDisponibles = computed(() =>
    Array.from(new Set(this.todosLosLibros().flatMap((l) => l.defects ?? []))),
  );

  protected readonly librosFiltrados = computed(() => {
    const catCode = this.categoriaActiva();
    const estados = this.estadosActivos();
    const idioma = this.idiomaActivo();
    const formato = this.formatoActivo();
    const defecto = this.defectoActivo();

    return this.todosLosLibros().filter((libro) => {
      if (catCode && !libro.categoryCodes.includes(catCode)) return false;
      if (estados.size > 0 && (!libro.condition || !estados.has(libro.condition))) return false;
      if (idioma && libro.language !== idioma) return false;
      if (formato && libro.binding_type !== formato) return false;
      if (defecto && !libro.defects?.includes(defecto)) return false;
      return true;
    });
  });

  protected readonly totalPaginas = computed(() =>
    Math.max(1, Math.ceil(this.librosFiltrados().length / this.porPagina)),
  );

  protected readonly paginasDisponibles = computed(() =>
    Array.from({ length: this.totalPaginas() }, (_, i) => i + 1),
  );

  protected readonly librosPaginados = computed(() => {
    const inicio = (this.paginaActual() - 1) * this.porPagina;
    return this.librosFiltrados().slice(inicio, inicio + this.porPagina);
  });

  ngOnInit(): void {
    const catInicial = this.route.snapshot.queryParamMap.get('category') ?? '';
    if (catInicial) this.categoriaActiva.set(catInicial);

    this.catalogService.getCategories().subscribe({
      next: (res) => this.categorias.set(res.data),
    });

    this.catalogService.getLanguages().subscribe({
      next: (res) => this.idiomas.set(res.data),
    });

    this.cargarLibros();
  }

  private cargarLibros(): void {
    this.cargando.set(true);
    this.catalogService.getBooks({ per_page: 50 }).subscribe({
      next: (res) => {
        const reales: LibroCatalogo[] = res.data.map((b: CatalogBook) => ({
          id: b.id,
          titulo: b.title,
          genero: b.categories?.map((c) => c.name).join(', ') || '',
          portada: b.cover_image_url ?? b.cover_url ?? b.photos?.[0]?.url ?? null,
          categoryCodes: b.categories?.map((c) => c.code) ?? [],
          condition: b.condition,
          language: b.language,
          binding_type: b.binding_type,
          defects: b.defects ?? [],
        }));

        this.todosLosLibros.set(reales);
        this.cargando.set(false);
      },
      error: () => this.cargando.set(false),
    });
  }

  protected cambiarPagina(pagina: number): void {
    if (pagina < 1 || pagina > this.totalPaginas()) return;
    this.paginaActual.set(pagina);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  protected seleccionarCategoria(code: string): void {
    this.categoriaActiva.set(code);
    this.paginaActual.set(1);
  }

  protected toggleEstado(valor: string): void {
    this.estadosActivos.update((prev) => {
      const next = new Set(prev);
      next.has(valor) ? next.delete(valor) : next.add(valor);
      return next;
    });
    this.paginaActual.set(1);
  }

  protected toggleRadio(sig: ReturnType<typeof signal<string>>, valor: string): void {
    sig.update((actual) => (actual === valor ? '' : valor));
    this.paginaActual.set(1);
  }

  protected limpiarFiltros(): void {
    this.categoriaActiva.set('');
    this.estadosActivos.set(new Set());
    this.idiomaActivo.set('');
    this.formatoActivo.set('');
    this.defectoActivo.set('');
    this.paginaActual.set(1);
  }
}
