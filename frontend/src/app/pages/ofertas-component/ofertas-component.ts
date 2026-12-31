import { DatePipe } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, NavigationEnd, Router, RouterLink } from '@angular/router';
import { filter, forkJoin } from 'rxjs';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { PerfilNav } from '../../components/perfil-nav/perfil-nav';
import { AuthService } from '../../core/auth.service';
import { AvisoService } from '../../core/aviso.service';
import { LibrosService } from '../../core/libros.service';
import { AdminBook, OfferItem, OfferStatus } from '../../core/models';
import { OfertasService } from '../../core/ofertas.service';
import { PerfilService } from '../../core/perfil.service';
import { AdminAviso } from '../admin/shared/admin-aviso/admin-aviso';

const ETIQUETA_ESTADO: Record<OfferStatus, string> = {
  pending: 'Pendiente',
  counteroffer: 'Contraoferta',
  accepted: 'Aceptada',
  rejected: 'Rechazada',
  cancelled: 'Cancelada',
  completed: 'Completada',
};

@Component({
  selector: 'app-ofertas',
  imports: [DatePipe, RouterLink, HeaderComponent, Footer, PerfilNav, FormsModule, AdminAviso],
  templateUrl: './ofertas-component.html',
  styleUrl: './ofertas-component.css',
})
export class OfertasComponent implements OnInit {
  private readonly ofertasService = inject(OfertasService);
  private readonly librosService = inject(LibrosService);
  private readonly avisos = inject(AvisoService);

  protected readonly misLibros = signal<AdminBook[]>([]);
  protected readonly libroSeleccionado = signal<AdminBook | null>(null);
  private readonly ofertasRecibidas = signal<OfferItem[]>([]);

  /** Las ofertas enviadas y recibidas del libro abierto. */
  protected readonly ofertasDelLibro = computed(() => {
    const libro = this.libroSeleccionado();
    return libro ? [...this.contraofertasDe(libro), ...this.ofertasRecibidas()] : [];
  });

  protected readonly cargando = signal(true);
  protected readonly cargandoDetalle = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly ocupado = signal<number | null>(null);

  private readonly perfilService = inject(PerfilService);

  protected readonly ofertaAValorar = signal<OfferItem | null>(null);
  protected readonly puntuacion = signal(5);
  protected readonly comentario = signal('');
  protected readonly enviandoValoracion = signal(false);
  protected readonly estrellasArray = [1, 2, 3, 4, 5];

  protected readonly nombresEstado = ETIQUETA_ESTADO;
  protected readonly filasFalsas = [1, 2, 3];

  protected readonly ofertaAContraofertar = signal<OfferItem | null>(null);
  protected readonly librosDelSolicitante = signal<AdminBook[]>([]);
  protected readonly cargandoLibrosSolicitante = signal(false);
  protected readonly libroContraofertaId = signal<number | null>(null);
  protected readonly mensajeContraoferta = signal('');
  protected readonly enviandoContraoferta = signal(false);

  protected readonly contraofertasPorResponder = signal<OfferItem[]>([]);

  private readonly recibidasPorLibro = signal<Record<number, number>>({});

  protected readonly tab = signal<'recibidas' | 'enviadas'>('recibidas');
  protected readonly tabLibro = signal<'recibidas' | 'enviadas'>('recibidas');
  protected readonly enviadas = signal<OfferItem[]>([]);
  protected readonly cargandoEnviadas = signal(false);

  protected readonly recibidasDelLibro = computed(() => {
    const miId = this.auth.user()?.id;
    return this.ofertasDelLibro().filter((o) => o.requester?.id !== miId);
  });

  protected readonly enviadasDelLibro = computed(() => {
    const miId = this.auth.user()?.id;
    return this.ofertasDelLibro().filter((o) => o.requester?.id === miId);
  });

  protected readonly ofertasVisibles = computed(() =>
    this.tabLibro() === 'recibidas' ? this.recibidasDelLibro() : this.enviadasDelLibro(),
  );

  protected readonly librosConOfertas = computed(() =>
    this.misLibros()
      .map((libro) => ({
        libro,
        ofertas: (this.recibidasPorLibro()[libro.id] ?? 0) + this.contraofertasDe(libro).length,
      }))
      .sort((a, b) => Number(b.ofertas > 0) - Number(a.ofertas > 0)),
  );

  protected readonly auth = inject(AuthService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);

  constructor() {
    // Una notificación puede traernos aquí estando ya en la página
    this.router.events
      .pipe(
        filter((evento) => evento instanceof NavigationEnd),
        takeUntilDestroyed(),
      )
      .subscribe(() => {
        if (this.libroDeLaUrl() && !this.cargando()) this.ngOnInit();
      });
  }

  ngOnInit(): void {
    this.cargarLibros();
    this.cargarContraofertas();
    this.cargarEnviadas();
  }

  protected cargarLibros(): void {
    this.cargando.set(true);
    this.error.set(null);

    forkJoin({
      libros: this.librosService.misLibros(1, '', 100),
      recibidas: this.ofertasService.contarRecibidasPorLibro(),
    }).subscribe({
      next: ({ libros, recibidas }) => {
        this.recibidasPorLibro.set(recibidas);
        this.misLibros.set(
          libros.data.filter((l) => l.status !== 'delivered' && l.status !== 'withdrawn'),
        );
        this.cargando.set(false);

        const libro = libros.data.find(({ id }) => id === this.libroDeLaUrl());
        if (libro) {
          this.abrirLibro(libro);
          if (this.route.snapshot.queryParamMap.get('tab') === 'enviadas') {
            this.tabLibro.set('enviadas');
          }
        }
      },
      error: () => {
        this.error.set('No se han podido cargar tus libros.');
        this.cargando.set(false);
      },
    });
  }

  /** El libro de `?book_id=`, que llega desde «Tu catálogo» y desde las notificaciones. */
  private libroDeLaUrl(): number {
    return Number(this.route.snapshot.queryParamMap.get('book_id'));
  }

  protected abrirLibro(libro: AdminBook, conEsqueleto = true): void {
    if (this.libroSeleccionado()?.id !== libro.id) this.ofertasRecibidas.set([]);
    this.libroSeleccionado.set(libro);
    if (conEsqueleto) {
      this.cargandoDetalle.set(true);
      this.tabLibro.set('recibidas');
    }
    this.error.set(null);

    this.ofertasService.getOfertasPorLibro(libro.id).subscribe({
      next: (res) => {
        this.ofertasRecibidas.set(res.data);
        this.cargandoDetalle.set(false);
      },
      error: () => {
        this.error.set('No se han podido cargar las ofertas de este libro.');
        this.cargandoDetalle.set(false);
      },
    });
  }

  /** Las contraofertas donde el libro propuesto por el otro es ESTE libro nuestro. */
  private contraofertasDe(libro: AdminBook): OfferItem[] {
    return this.contraofertasPorResponder().filter((o) => o.offered_book?.id === libro.id);
  }

  protected puedoResponder(oferta: OfferItem): boolean {
    const miId = this.auth.user()?.id;
    if (!miId) return false;

    if (oferta.status === 'pending') {
      // Oferta inicial: responde el dueño del libro pedido (NO el solicitante)
      return oferta.requester?.id !== miId;
    }

    if (oferta.status === 'counteroffer') {
      // Contraoferta: responde el solicitante original (Paula)
      return oferta.requester?.id === miId;
    }

    return false;
  }

  protected cargarContraofertas(): void {
    const miId = this.auth.user()?.id;
    if (!miId) return;

    this.ofertasService.getOfertasEnviadas().subscribe({
      next: (res) => {
        this.contraofertasPorResponder.set(
          res.data.filter(
            (o) =>
              (o.status === 'pending' || o.status === 'counteroffer' || o.status === 'accepted') &&
              o.requester?.id === miId,
          ),
        );
      },
    });
  }

  protected volverALibros(): void {
    this.libroSeleccionado.set(null);
    this.error.set(null);
    if (this.libroDeLaUrl()) this.router.navigate(['/perfil/ofertas']);
  }

  protected imagenLibro(libro: AdminBook): string | null {
    return libro.cover_url ?? libro.photos?.[0]?.url ?? null;
  }

  private refrescarDetalle(): void {
    this.cargarContraofertas();
    this.cargarEnviadas();
    this.ofertasService.contarRecibidasPorLibro().subscribe({
      next: (recibidas) => this.recibidasPorLibro.set(recibidas),
    });
    const libro = this.libroSeleccionado();
    if (libro) {
      this.abrirLibro(libro, false);
    }
  }

  protected aceptar(oferta: OfferItem): void {
    if (this.ocupado()) return;
    this.ocupado.set(oferta.id);

    this.ofertasService.aceptar(oferta.id).subscribe({
      next: () => {
        this.ocupado.set(null);
        this.avisos.exito('Oferta aceptada.');
        this.refrescarDetalle();
      },
      error: (err) => {
        this.ocupado.set(null);
        this.avisos.error(err?.error?.message ?? 'No se pudo aceptar la oferta.');
      },
    });
  }

  protected rechazar(oferta: OfferItem): void {
    if (this.ocupado()) return;
    this.ocupado.set(oferta.id);

    this.ofertasService.rechazar(oferta.id).subscribe({
      next: () => {
        this.ocupado.set(null);
        this.avisos.exito('Oferta rechazada.');
        this.refrescarDetalle();
      },
      error: (err) => {
        this.ocupado.set(null);
        this.avisos.error(err?.error?.message ?? 'No se pudo rechazar la oferta.');
      },
    });
  }

  protected cancelar(oferta: OfferItem): void {
    if (this.ocupado()) return;
    this.ocupado.set(oferta.id);

    this.ofertasService.cancelar(oferta.id).subscribe({
      next: () => {
        this.ocupado.set(null);
        this.avisos.exito('Oferta cancelada.');
        this.refrescarDetalle();
      },
      error: (err) => {
        this.ocupado.set(null);
        this.avisos.error(err?.error?.message ?? 'No se pudo cancelar la oferta.');
      },
    });
  }

  protected abrirModalValoracion(oferta: OfferItem): void {
    this.ofertaAValorar.set(oferta);
    this.puntuacion.set(5);
    this.comentario.set('');
  }

  protected cerrarModalValoracion(): void {
    if (this.enviandoValoracion()) return;
    this.ofertaAValorar.set(null);
  }

  protected enviarValoracion(): void {
    const oferta = this.ofertaAValorar();
    if (!oferta || this.enviandoValoracion()) return;

    this.enviandoValoracion.set(true);

    this.perfilService
      .crearValoracion(oferta.id, {
        score: this.puntuacion(),
        comment: this.comentario().trim() || null,
      })
      .subscribe({
        next: () => {
          this.enviandoValoracion.set(false);
          this.ofertaAValorar.set(null);
          this.avisos.exito('¡Gracias por tu valoración!');
          this.refrescarDetalle();
        },
        error: (err) => {
          this.enviandoValoracion.set(false);
          this.avisos.error(err?.error?.message ?? 'No se pudo guardar la valoración.');
        },
      });
  }

  protected cambiarTab(nueva: 'recibidas' | 'enviadas'): void {
    this.tab.set(nueva);
    this.error.set(null);
    if (nueva === 'enviadas') {
      this.volverALibros();
      this.cargarEnviadas();
    }
  }

  protected cargarEnviadas(): void {
    this.cargandoEnviadas.set(true);
    this.ofertasService.getOfertasEnviadas().subscribe({
      next: (res) => {
        this.enviadas.set(res.data);
        this.cargandoEnviadas.set(false);
      },
      error: () => {
        this.error.set('No se han podido cargar tus ofertas enviadas.');
        this.cargandoEnviadas.set(false);
      },
    });
  }

  protected abrirContraoferta(oferta: OfferItem): void {
    const userId = oferta.requester?.id;
    if (!userId) return;

    this.ofertaAContraofertar.set(oferta);
    this.libroContraofertaId.set(null);
    this.mensajeContraoferta.set('');
    this.cargandoLibrosSolicitante.set(true);

    this.librosService.librosDeUsuario(userId).subscribe({
      next: (res) => {
        const lista = res.data.filter(
          (l) =>
            l.status !== 'delivered' &&
            l.status !== 'withdrawn' &&
            !l.is_donation &&
            l.id !== oferta.offered_book?.id,
        );
        this.librosDelSolicitante.set(lista);
        this.cargandoLibrosSolicitante.set(false);
      },
      error: () => {
        this.cargandoLibrosSolicitante.set(false);
        this.avisos.error('No se pudieron cargar los libros del usuario.');
      },
    });
  }

  protected cerrarContraoferta(): void {
    if (this.enviandoContraoferta()) return;
    this.ofertaAContraofertar.set(null);
  }

  protected enviarContraoferta(): void {
    const oferta = this.ofertaAContraofertar();
    const bookId = this.libroContraofertaId();
    if (!oferta || !bookId || this.enviandoContraoferta()) return;

    this.enviandoContraoferta.set(true);

    this.ofertasService
      .contraofertar(oferta.id, {
        offered_book_id: bookId,
        message: this.mensajeContraoferta().trim() || null,
      })
      .subscribe({
        next: () => {
          this.enviandoContraoferta.set(false);
          this.ofertaAContraofertar.set(null);
          this.avisos.exito('Contraoferta enviada.');
          this.refrescarDetalle();
        },
        error: (err) => {
          this.enviandoContraoferta.set(false);
          this.avisos.error(err?.error?.message ?? 'No se pudo enviar la contraoferta.');
        },
      });
  }

  protected confirmarEntrega(oferta: OfferItem): void {
    if (this.ocupado()) return;
    this.ocupado.set(oferta.id);

    this.ofertasService.confirmarEntrega(oferta.id).subscribe({
      next: () => {
        this.ocupado.set(null);
        this.avisos.exito('Entrega confirmada.');
        this.refrescarDetalle();
      },
      error: (err) => {
        this.ocupado.set(null);
        this.avisos.error(err?.error?.message ?? 'No se pudo confirmar la entrega.');
      },
    });
  }
}
