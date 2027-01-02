import { DatePipe, NgTemplateOutlet } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { forkJoin } from 'rxjs';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { PopularBooks } from '../../components/popular-books/popular-books';
import { AuthService } from '../../core/auth.service';
import { CatalogService } from '../../core/catalog.service';
import { largeCover, originalCover } from '../../core/cover';
import { BookDetail } from '../../core/models';
import { MOTIVO_NO_DISPONIBLE } from '../../core/motivo-libro';

import { ModalDenuncia } from '../../components/modal-denuncia/modal-denuncia';
import { AvisoService } from '../../core/aviso.service';
import { ChatService } from '../../core/chat.service';
import { LibrosService } from '../../core/libros.service';
import { AdminBook, OfferItem } from '../../core/models';
import { MAX_OFERTAS_POR_LIBRO, OfertasService } from '../../core/ofertas.service';
import { AdminAviso } from '../admin/shared/admin-aviso/admin-aviso';

@Component({
  selector: 'app-libro-detalle',
  standalone: true,
  imports: [
    HeaderComponent,
    Footer,
    RouterLink,
    DatePipe,
    FormsModule,
    ModalDenuncia,
    NgTemplateOutlet,
    PopularBooks,
    AdminAviso,
  ],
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

  private readonly librosService = inject(LibrosService);
  private readonly ofertasService = inject(OfertasService);
  private readonly avisos = inject(AvisoService);
  private readonly chat = inject(ChatService);

  protected readonly modalOfertaAbierto = signal(false);
  protected readonly misLibros = signal<AdminBook[]>([]);
  protected readonly cargandoMisLibros = signal(false);
  protected readonly libroOfrecidoId = signal<number | null>(null);
  protected readonly mensajeOferta = signal('');
  protected readonly enviandoOferta = signal(false);

  protected readonly maxOfertas = MAX_OFERTAS_POR_LIBRO;
  private readonly enviadas = signal<OfferItem[]>([]);
  /** El libro elegido que ya está en 10 ofertas: la ventana enseña cuáles para cancelar una. */
  protected readonly libroAlLimite = signal<AdminBook | null>(null);
  protected readonly ofertaPorCancelar = signal<number | null>(null);
  protected readonly cancelandoOferta = signal(false);

  protected readonly ofertaActivaId = signal<number | null>(null);
  protected readonly ofertaAceptada = signal(false);
  protected readonly motivos = MOTIVO_NO_DISPONIBLE;
  protected readonly ofertaActiva = computed(() => this.ofertaActivaId() !== null);
  protected readonly denunciando = signal(false);

  /** Combina las fotos subidas y la portada oficial sin duplicados. */
  protected readonly imagenes = computed(() => {
    const b = this.libro();
    if (!b) return [];
    const urls: string[] = [];

    const portada = b.cover_url || b.cover_image_url;
    if (portada) {
      urls.push(largeCover(portada));
    }

    for (const foto of b.photos ?? []) {
      if (foto.url && !urls.includes(foto.url)) {
        urls.push(foto.url);
      }
    }

    return urls;
  });

  protected readonly imagenActual = computed(() => {
    const lista = this.imagenes();
    if (!lista.length) return null;
    return lista[this.indiceImagen()] ?? lista[0];
  });

  protected readonly imagenOriginal = computed(() => originalCover(this.imagenActual() ?? ''));

  /** Ancho entre alto de la foto que se ve; 2/3 es lo normal en una portada. */
  protected readonly proporcion = signal(2 / 3);

  protected medirImagen(evento: Event): void {
    const { naturalWidth, naturalHeight } = evento.target as HTMLImageElement;
    if (naturalHeight) this.proporcion.set(naturalWidth / naturalHeight);
  }

  /** Si no hay original, la ampliación se queda con la imagen de la ficha. */
  protected sinOriginal(evento: Event): void {
    const imagen = evento.target as HTMLImageElement;
    const actual = this.imagenActual();
    if (actual && imagen.src !== actual) imagen.src = actual;
  }

  protected readonly tieneDisponibles = computed(() =>
    this.misLibros().some((l) => !this.esBloqueado(l)),
  );

  protected esBloqueado(libro: AdminBook): boolean {
    return this.motivos[libro.status] !== null;
  }

  protected ofertasCon(libroId: number | null): OfferItem[] {
    return this.enviadas().filter((o) => o.offered_book?.id === libroId);
  }

  protected elegirLibro(libro: AdminBook): void {
    if (this.ofertasCon(libro.id).length < MAX_OFERTAS_POR_LIBRO) {
      this.libroOfrecidoId.set(libro.id);
    } else {
      this.ofertaPorCancelar.set(null);
      this.libroAlLimite.set(libro);
    }
  }

  /** Cancela una de las 10 y vuelve al formulario con ese libro ya elegido. */
  protected cancelarOferta(oferta: OfferItem, libro: AdminBook): void {
    if (this.cancelandoOferta()) return;
    this.cancelandoOferta.set(true);

    const contraoferta = oferta.status === 'counteroffer';
    const peticion = contraoferta
      ? this.ofertasService.rechazar(oferta.id)
      : this.ofertasService.cancelar(oferta.id);

    peticion.subscribe({
      next: () => {
        this.cancelandoOferta.set(false);
        this.enviadas.update((ofertas) => ofertas.filter(({ id }) => id !== oferta.id));
        this.libroAlLimite.set(null);
        this.libroOfrecidoId.set(libro.id);
        setTimeout(() =>
          document
            .querySelector('.opcion-libro.seleccionado')
            ?.scrollIntoView({ block: 'nearest' }),
        );
        this.avisos.exito(contraoferta ? 'Contraoferta rechazada.' : 'Oferta cancelada.');
      },
      error: (err) => {
        this.cancelandoOferta.set(false);
        this.avisos.error(err?.error?.message ?? 'No se ha podido cancelar la oferta.');
        this.cargarMisLibros();
      },
    });
  }

  /** Por qué no se puede pedir; null si se puede. Un libro `locked` todavía admite ofertas. */
  protected readonly noDisponible = computed(() => {
    switch (this.libro()?.status) {
      case 'available':
      case 'locked':
        return null;
      case 'reserved':
        return 'Reservado en otro intercambio';
      case 'delivered':
        return 'Ya entregado';
      default:
        return 'No disponible';
    }
  });

  protected readonly etiquetas = computed(() => {
    const b = this.libro();
    if (!b) return [];
    return [b.condition, ...(b.categories ?? []), b.language, b.binding_type].flatMap((dato) =>
      dato ? [dato.name] : [],
    );
  });

  /** Solo los datos que ha rellenado el propietario. */
  protected readonly caracteristicas = computed(() => {
    const b = this.libro();
    if (!b) return [];
    return [
      { nombre: 'ISBN', valor: b.isbn },
      { nombre: 'Fecha de publicación', valor: b.publication_year },
      { nombre: 'Editorial', valor: b.publisher },
      { nombre: 'Lugar de publicación', valor: b.publication_place },
      { nombre: 'Edición', valor: b.edition_name },
      { nombre: 'Número de páginas', valor: b.page_count },
      { nombre: 'Idioma', valor: b.language?.name },
      { nombre: 'Encuadernación', valor: b.binding_type?.name },
    ].filter((dato) => dato.valor);
  });

  protected readonly defectosTexto = computed(() => {
    const lista = this.libro()?.defects ?? [];
    return lista.length ? lista.map((d) => d.name).join(', ') : 'Sin defectos';
  });

  protected readonly ubicacionTexto = computed(() => {
    const km = this.libro()?.distance_km;
    if (km === null || km === undefined) {
      return this.auth.isLoggedIn()
        ? 'Ubicación no disponible'
        : 'Inicia sesión para ver la distancia';
    }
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
      this.proporcion.set(2 / 3);
      this.avatarRoto.set(false);
      this.ofertaActivaId.set(null);
      this.ofertaAceptada.set(false);

      this.catalogService.getBook(id).subscribe({
        next: (data) => {
          this.libro.set(data);
          this.cargando.set(false);

          // Comprobar si el usuario ya tiene una oferta activa para este libro
          if (this.auth.user() && !data.is_mine) {
            this.comprobarOfertaActiva(data.id);
          }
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

  /** Deslizar para ver más fotos si las hay (subidas por usuario) */
  private inicioGesto: Touch | null = null;

  protected empezarGesto(evento: TouchEvent): void {
    const ampliando = evento.touches.length > 1 || (window.visualViewport?.scale ?? 1) > 1.01;
    this.inicioGesto = ampliando ? null : evento.touches[0];
  }

  protected terminarGesto(evento: TouchEvent): void {
    if (!this.inicioGesto) return;
    const fin = evento.changedTouches[0];
    const x = fin.clientX - this.inicioGesto.clientX;
    const y = fin.clientY - this.inicioGesto.clientY;
    this.inicioGesto = null;

    if (Math.abs(x) < 50 || Math.abs(x) < Math.abs(y)) return;
    if (x < 0) this.siguienteImagen();
    else this.anteriorImagen();
  }

  protected seleccionarImagen(index: number): void {
    this.indiceImagen.set(index);
  }

  protected ofertar(): void {
    const b = this.libro();
    if (!b) return;

    if (!this.auth.user()) {
      this.router.navigate(['/login']);
      return;
    }

    this.modalOfertaAbierto.set(true);
    this.libroOfrecidoId.set(null);
    this.libroAlLimite.set(null);
    this.mensajeOferta.set('');

    if (b.is_donation) return;

    if (this.ofertaActiva()) {
      this.avisos.error('Ya tienes una oferta activa para este libro.');
      return;
    }

    this.cargarMisLibros();
  }

  private cargarMisLibros(): void {
    this.libroAlLimite.set(null);
    this.cargandoMisLibros.set(true);
    forkJoin({
      libros: this.librosService.misLibros(1, '', 100),
      enviadas: this.ofertasService.getEnviadasAbiertas(),
    }).subscribe({
      next: ({ libros, enviadas }) => {
        const activos = libros.data.filter(
          (l) => l.status !== 'delivered' && l.status !== 'withdrawn' && !l.is_donation,
        );
        this.misLibros.set(activos);
        this.enviadas.set(enviadas);
        this.cargandoMisLibros.set(false);
      },
      error: () => {
        this.avisos.error('No se han podido cargar tus libros.');
        this.cargandoMisLibros.set(false);
      },
    });
  }

  protected cerrarModalOferta(): void {
    if (this.enviandoOferta() || this.cancelandoOferta()) return;
    this.modalOfertaAbierto.set(false);
  }

  protected imagenLibroPropio(libro: AdminBook): string | null {
    return libro.cover_url ?? libro.photos?.[0]?.url ?? null;
  }

  protected enviarOferta(): void {
    const b = this.libro();
    if (!b || this.enviandoOferta()) return;

    if (!b.is_donation && !this.libroOfrecidoId()) {
      this.avisos.error('Selecciona uno de tus libros para ofrecer a cambio.');
      return;
    }

    this.enviandoOferta.set(true);

    this.ofertasService
      .crearOferta({
        requested_book_id: b.id,
        offered_book_id: b.is_donation ? null : this.libroOfrecidoId(),
        type: b.is_donation ? 'donation' : 'trade',
        message: this.mensajeOferta().trim() || null,
      })
      .subscribe({
        next: () => {
          this.enviandoOferta.set(false);
          this.modalOfertaAbierto.set(false);
          this.comprobarOfertaActiva(b.id);
          this.avisos.exito(
            b.is_donation ? '¡Solicitud de donación enviada!' : '¡Oferta enviada correctamente!',
          );
        },
        error: (err) => {
          this.enviandoOferta.set(false);
          this.avisos.error(
            err?.error?.message ??
              `No se ha podido enviar la ${b.is_donation ? 'solicitud' : 'oferta'}.`,
          );
        },
      });
  }

  private comprobarOfertaActiva(libroId: number): void {
    this.chat.conversaciones('sent').subscribe({
      next: (res) => {
        const activa = res.data.find((o) => o.requested_book?.id === libroId);
        this.ofertaActivaId.set(activa?.id ?? null);
        this.ofertaAceptada.set(activa?.status === 'accepted');
      },
    });
  }

  protected abrirChat(): void {
    const id = this.ofertaActivaId();
    if (id) {
      this.router.navigate(['/mensajes', id]);
    }
  }

  protected denunciar(): void {
    if (!this.auth.isLoggedIn()) {
      this.router.navigate(['/login']);
      return;
    }
    this.denunciando.set(true);
  }
}
