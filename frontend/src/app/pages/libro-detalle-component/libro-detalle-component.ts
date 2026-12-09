import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { AuthService } from '../../core/auth.service';
import { CatalogService } from '../../core/catalog.service';
import { BookDetail } from '../../core/models';

@Component({
  selector: 'app-libro-detalle',
  standalone: true,
  imports: [HeaderComponent, Footer, RouterLink],
  templateUrl: './libro-detalle-component.html',
  styleUrl: './libro-detalle-component.css',
})
export class LibroDetalleComponent implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly catalogService = inject(CatalogService);
  protected readonly auth = inject(AuthService);

  protected readonly libro = signal<BookDetail | null>(null);
  protected readonly cargando = signal(true);
  protected readonly noEncontrado = signal(false);
  protected readonly indiceImagen = signal(0);
  protected readonly avatarRoto = signal(false);

  /** Combina las fotos subidas y la portada oficial sin duplicados. */
  protected readonly imagenes = computed(() => {
    const b = this.libro();
    if (!b) return [];
    const urls: string[] = [];

    for (const foto of b.photos ?? []) {
      if (foto.url && !urls.includes(foto.url)) {
        urls.push(foto.url);
      }
    }

    const portada = b.cover_url || b.cover_image_url;
    if (portada && !urls.includes(portada)) {
      urls.push(portada);
    }

    return urls;
  });

  protected readonly imagenActual = computed(() => {
    const lista = this.imagenes();
    if (!lista.length) return null;
    return lista[this.indiceImagen()] ?? lista[0];
  });

  protected readonly defectosTexto = computed(() => {
    const lista = this.libro()?.defects ?? [];
    return lista.length ? lista.map((d) => d.name).join(', ') : 'Sin defectos';
  });

  protected readonly ubicacionTexto = computed(() => {
    const km = this.libro()?.distance_km;
    if (km === null || km === undefined) return 'Ubicación no disponible';
    return km < 1 ? 'A menos de 1 km' : `A ${km.toFixed(1).replace('.', ',')} km`;
  });

  protected readonly valoracionTexto = computed(() => {
    const avg = this.libro()?.owner?.average_rating;
    return avg !== null && avg !== undefined
      ? avg.toFixed(1).replace('.', ',')
      : 'Sin valoraciones';
  });

  ngOnInit(): void {
    this.route.paramMap.subscribe((params) => {
      window.scrollTo({ top: 0, behavior: 'instant' });
      const id = params.get('id');
      if (!id) {
        this.noEncontrado.set(true);
        this.cargando.set(false);
        return;
      }

      this.cargando.set(true);
      this.noEncontrado.set(false);
      this.indiceImagen.set(0);
      this.avatarRoto.set(false);

      this.catalogService.getBook(id).subscribe({
        next: (data) => {
          this.libro.set(data);
          this.cargando.set(false);
        },
        error: () => {
          this.noEncontrado.set(true);
          this.cargando.set(false);
        },
      });
    });
  }

  protected anteriorImagen(): void {
    const total = this.imagenes().length;
    if (total <= 1) return;
    this.indiceImagen.update((i) => (i - 1 + total) % total);
  }

  protected siguienteImagen(): void {
    const total = this.imagenes().length;
    if (total <= 1) return;
    this.indiceImagen.update((i) => (i + 1) % total);
  }

  protected seleccionarImagen(index: number): void {
    this.indiceImagen.set(index);
  }

  protected ofertar(): void {
    if (!this.auth.isLoggedIn()) {
      this.router.navigate(['/login']);
      return;
    }
    // Aquí conectarás con el modal o ruta de crear oferta de trueque/donación
  }

  protected abrirChat(): void {
    if (!this.auth.isLoggedIn()) {
      this.router.navigate(['/login']);
      return;
    }
    // Aquí conectarás con la vista de chat con el propietario
  }

  protected denunciar(): void {
    if (!this.auth.isLoggedIn()) {
      this.router.navigate(['/login']);
      return;
    }
    // Aquí conectarás con el modal de denuncia de publicación
  }
}
