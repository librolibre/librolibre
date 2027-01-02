import { DatePipe, NgTemplateOutlet } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, NavigationEnd, Router, RouterLink } from '@angular/router';
import { Observable, Subscription, filter, forkJoin, of } from 'rxjs';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { ModalDenuncia } from '../../components/modal-denuncia/modal-denuncia';
import { PerfilNav } from '../../components/perfil-nav/perfil-nav';
import { AuthService } from '../../core/auth.service';
import { AvisoService } from '../../core/aviso.service';
import { LibrosService } from '../../core/libros.service';
import { AdminBook, OfferItem, OfferStatus, Paginated, UserSummary } from '../../core/models';
import { MOTIVO_NO_DISPONIBLE } from '../../core/motivo-libro';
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

const ICONO_ESTADO: Record<OfferStatus, string> = {
  pending: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18M12 7v5l3 2',
  counteroffer: 'M17 2l4 4-4 4M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1-3 3H3',
  accepted: 'M5 13l4 4L19 7',
  rejected: 'M6 6l12 12M18 6L6 18',
  cancelled: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18M6 6l12 12',
  completed: 'M2 13l4 4L16 7M11 16l1 1L22 7',
};

/** Las mismas que manda la API. */
const OFERTAS_POR_PAGINA = 20;

type Vista = 'recibidas' | 'enviadas' | 'historial';

interface Confirmacion {
  titulo: string;
  texto: string;
  boton: string;
  hacer: () => void;
}

@Component({
  selector: 'app-ofertas',
  imports: [
    DatePipe,
    NgTemplateOutlet,
    FormsModule,
    RouterLink,
    HeaderComponent,
    Footer,
    PerfilNav,
    AdminAviso,
    ModalDenuncia,
  ],
  templateUrl: './ofertas-component.html',
  styleUrl: './ofertas-component.css',
  host: { '(document:keydown.escape)': 'onEscape()' },
})
export class OfertasComponent implements OnInit {
  private readonly ofertasService = inject(OfertasService);
  private readonly librosService = inject(LibrosService);
  private readonly perfilService = inject(PerfilService);
  private readonly avisos = inject(AvisoService);
  private readonly auth = inject(AuthService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);

  protected readonly nombresEstado = ETIQUETA_ESTADO;
  protected readonly iconosEstado = ICONO_ESTADO;
  protected readonly motivos = MOTIVO_NO_DISPONIBLE;
  protected readonly filasFalsas = [1, 2, 3];
  protected readonly estrellasArray = [1, 2, 3, 4, 5];
  protected readonly vistas: { id: Vista; nombre: string }[] = [
    { id: 'recibidas', nombre: 'Recibidas' },
    { id: 'enviadas', nombre: 'Enviadas' },
    { id: 'historial', nombre: 'Historial' },
  ];

  protected readonly vista = signal<Vista>('recibidas');
  protected readonly tabLibro = signal<'recibidas' | 'enviadas'>('recibidas');
  protected readonly libroId = signal<number | null>(null);
  protected readonly paginaActual = signal(1);

  /** La página abierta de mis libros y la de «Historial», tal como llegan de la API. */
  private readonly misLibros = signal<Paginated<AdminBook> | null>(null);
  private readonly historial = signal<Paginated<OfferItem> | null>(null);
  protected readonly libroSeleccionado = signal<AdminBook | null>(null);
  /** Todas las que siguen en curso: hacen falta para contar las de cada libro. */
  protected readonly recibidas = signal<OfferItem[]>([]);
  protected readonly enviadas = signal<OfferItem[]>([]);
  /** Nota media de quien pide una donación: su solicitud no trae ningún libro suyo con ella. */
  private readonly notas = signal<Record<number, number | null>>({});

  private carga?: Subscription;
  protected readonly cargando = signal(true);
  protected readonly error = signal<string | null>(null);
  protected readonly ocupado = signal<number | null>(null);
  protected readonly porConfirmar = signal<Confirmacion | null>(null);
  protected readonly denunciando = signal<{ usuario: UserSummary; ofertaId: number } | null>(null);

  // Modal de valoración (al completarse una entrega)
  protected readonly ofertaAValorar = signal<OfferItem | null>(null);
  protected readonly puntuacion = signal(5);
  protected readonly comentario = signal('');
  protected readonly enviandoValoracion = signal(false);

  // Modal de contraoferta
  protected readonly ofertaAContraofertar = signal<OfferItem | null>(null);
  protected readonly librosDelSolicitante = signal<AdminBook[]>([]);
  protected readonly cargandoLibrosSolicitante = signal(false);
  protected readonly libroContraofertaId = signal<number | null>(null);
  protected readonly mensajeContraoferta = signal('');
  protected readonly enviandoContraoferta = signal(false);

  protected readonly recibidasDelLibro = computed(() => this.recibidasPor(this.libroId()));
  /** Las ofertas que he enviado a cambio de este libro. */
  protected readonly enviadasDelLibro = computed(() => this.enviadasCon(this.libroId()));

  protected readonly librosConOfertas = computed(() =>
    (this.misLibros()?.data ?? [])
      .filter((libro) => libro.status !== 'delivered' && libro.status !== 'withdrawn')
      .map((libro) => ({
        libro,
        ofertas: this.recibidasPor(libro.id).length + this.enviadasCon(libro.id).length,
      }))
      .sort((a, b) => Number(b.ofertas > 0) - Number(a.ofertas > 0)),
  );

  private readonly ofertasDeLaLista = computed(() => {
    if (!this.libroId()) return this.enviadas();
    return this.tabLibro() === 'recibidas' ? this.recibidasDelLibro() : this.enviadasDelLibro();
  });

  protected readonly ofertasVisibles = computed(() => {
    if (this.vista() === 'historial') return this.historial()?.data ?? [];
    const desde = (this.paginaActual() - 1) * OFERTAS_POR_PAGINA;
    return this.ofertasDeLaLista().slice(desde, desde + OFERTAS_POR_PAGINA);
  });

  protected readonly totalPaginas = computed(() => {
    if (this.vista() === 'historial') return this.historial()?.meta.last_page ?? 1;
    if (this.vista() === 'recibidas' && !this.libroId()) {
      return this.misLibros()?.meta.last_page ?? 1;
    }
    return Math.max(1, Math.ceil(this.ofertasDeLaLista().length / OFERTAS_POR_PAGINA));
  });

  protected readonly paginasDisponibles = computed(() =>
    Array.from({ length: this.totalPaginas() }, (_, i) => i + 1),
  );

  protected readonly textoVacio = computed(() => {
    if (this.libroId()) {
      return this.tabLibro() === 'recibidas'
        ? 'No has recibido ofertas por este libro.'
        : 'No has enviado ninguna oferta con este libro.';
    }
    return this.vista() === 'historial'
      ? 'Aquí verás los intercambios completados y las ofertas rechazadas o canceladas.'
      : 'No tienes ninguna oferta enviada en curso.';
  });

  constructor() {
    // Las pestañas, los libros y las notificaciones cambian la dirección sin salir de la página
    this.router.events
      .pipe(
        filter((evento) => evento instanceof NavigationEnd),
        takeUntilDestroyed(),
      )
      .subscribe(() => this.abrirUrl());
  }

  ngOnInit(): void {
    this.abrirUrl();
  }

  protected onEscape(): void {
    this.porConfirmar.set(null);
    this.cerrarModalValoracion();
    this.cerrarContraoferta();
  }

  /** `?book_id=` abre un libro, `?tab=` una pestaña y `?page=` una página. */
  private abrirUrl(): void {
    const params = this.route.snapshot.queryParamMap;
    const tab = params.get('tab');
    const libroId = Number(params.get('book_id')) || null;

    const otroLibro = libroId !== this.libroId();

    if (otroLibro) this.libroSeleccionado.set(null);
    this.libroId.set(libroId);
    this.tabLibro.set(tab === 'enviadas' ? 'enviadas' : 'recibidas');
    this.vista.set(!libroId && (tab === 'enviadas' || tab === 'historial') ? tab : 'recibidas');
    this.paginaActual.set(Number(params.get('page')) || 1);
    // Entre las pestañas de un libro, o al abrir «Enviadas», ya está todo cargado
    if (otroLibro || (!libroId && this.vista() !== 'enviadas')) this.cargando.set(true);
    this.cargar();
  }

  private cargar(): void {
    this.error.set(null);
    this.carga?.unsubscribe();

    const libroId = this.libroId();
    const enHistorial = this.vista() === 'historial';
    const enLibros = this.vista() === 'recibidas' && !libroId;

    this.carga = forkJoin({
      recibidas: this.ofertasService.getTodas('received'),
      enviadas: this.ofertasService.getTodas('sent'),
      libro: libroId ? this.librosService.obtener(libroId) : of(null),
      misLibros: enLibros ? this.librosService.misLibros(this.paginaActual()) : of(null),
      historial: enHistorial
        ? this.ofertasService.getOfertas('history', this.paginaActual())
        : of(null),
    }).subscribe({
      next: (datos) => {
        this.recibidas.set(datos.recibidas);
        this.enviadas.set(datos.enviadas);
        this.libroSeleccionado.set(datos.libro);
        this.misLibros.set(datos.misLibros);
        this.historial.set(datos.historial);
        this.cargando.set(false);
        this.cargarNotas();
      },
      error: () => {
        this.error.set('No se han podido cargar tus ofertas.');
        this.cargando.set(false);
      },
    });
  }

  private cargarNotas(): void {
    const ids = this.recibidasDelLibro()
      .filter(({ type }) => type === 'donation')
      .map(({ requester }) => requester.id)
      .filter((id) => id && !(id in this.notas()));

    for (const id of new Set(ids)) {
      this.perfilService.getUser(id).subscribe({
        next: ({ average_rating }) =>
          this.notas.update((notas) => ({ ...notas, [id]: average_rating })),
        error: () => undefined,
      });
    }
  }

  private recibidasPor(libroId: number | null): OfferItem[] {
    return this.recibidas().filter((o) => o.requested_book.id === libroId);
  }

  private enviadasCon(libroId: number | null): OfferItem[] {
    return this.enviadas().filter((o) => o.offered_book && o.offered_book.id === libroId);
  }

  protected cambiarVista(vista: Vista): void {
    this.router.navigate(['/perfil/ofertas'], { queryParams: { tab: vista } });
  }

  protected cambiarTabLibro(tab: 'recibidas' | 'enviadas'): void {
    this.router.navigate(['/perfil/ofertas'], { queryParams: { book_id: this.libroId(), tab } });
  }

  protected cambiarPagina(page: number): void {
    if (page < 1 || page > this.totalPaginas()) return;
    this.router.navigate([], { queryParams: { page }, queryParamsHandling: 'merge' });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  protected abrirLibro(libro: AdminBook): void {
    this.router.navigate(['/perfil/ofertas'], { queryParams: { book_id: libro.id } });
  }

  protected volverALibros(): void {
    this.router.navigate(['/perfil/ofertas']);
  }

  /** Le da el tipo a la oferta que recibe la plantilla de la tarjeta. */
  protected comoOferta = (oferta: OfferItem) => oferta;

  protected esEnviada(oferta: OfferItem): boolean {
    return oferta.requester.id === this.auth.user()?.id;
  }

  /** La valoración media de quien me pide un libro; vacío si no se sabe. */
  protected nota(oferta: OfferItem): string {
    const nota = oferta.offered_book?.owner
      ? oferta.offered_book.owner.average_rating
      : this.notas()[oferta.requester.id];
    if (nota === undefined) return '';
    return nota === null ? 'Sin valoraciones' : `★ ${nota.toFixed(1).replace('.', ',')}`;
  }

  protected imagenLibro(libro: AdminBook): string | null {
    return libro.cover_url ?? libro.photos?.[0]?.url ?? null;
  }

  /** El dueño responde a una oferta pendiente; quien la envió, a una contraoferta. */
  protected puedoResponder(oferta: OfferItem): boolean {
    return this.esEnviada(oferta) ? oferta.status === 'counteroffer' : oferta.status === 'pending';
  }

  /** Solo quien la envió cancela una oferta pendiente; un intercambio aceptado, cualquiera de los dos. */
  protected puedoCancelar(oferta: OfferItem): boolean {
    return oferta.status === 'accepted' || (oferta.status === 'pending' && this.esEnviada(oferta));
  }

  protected pedirAceptar(oferta: OfferItem): void {
    const { requester, owner, requested_book: pedido, offered_book: ofrecido } = oferta;
    const [doy, recibo] = this.esEnviada(oferta) ? [ofrecido, pedido] : [pedido, ofrecido];
    const donacion = oferta.type === 'donation';

    this.porConfirmar.set({
      titulo: donacion
        ? `¿Donar «${pedido.title}» a ${requester.username}?`
        : `¿Aceptar el trueque con ${this.esEnviada(oferta) ? owner.username : requester.username}?`,
      texto: donacion
        ? 'El libro quedará reservado y las demás solicitudes que tenga se rechazarán.'
        : `Darás «${doy?.title}» y recibirás «${recibo?.title}». Los dos libros quedarán reservados y se cerrarán las demás ofertas en las que aparezcan.`,
      boton: donacion ? 'Sí, donar' : 'Sí, aceptar',
      hacer: () =>
        this.enviar(
          oferta,
          this.ofertasService.aceptar(oferta.id),
          donacion ? 'Solicitud aceptada.' : 'Oferta aceptada.',
        ),
    });
  }

  protected pedirCancelar(oferta: OfferItem): void {
    const otra = this.esEnviada(oferta) ? oferta.owner : oferta.requester;
    const aceptada = oferta.status === 'accepted';
    const donacion = oferta.type === 'donation';
    const nombre = donacion ? 'solicitud' : 'oferta';

    const otras = this.enviadasCon(oferta.offered_book?.id ?? null).length - 1;
    let consecuencia = `«${oferta.offered_book?.title}» ${
      otras > 0
        ? `seguirá en ${otras === 1 ? 'tu otra oferta' : `tus otras ${otras} ofertas`}.`
        : 'volverá a estar disponible.'
    }`;
    if (donacion) {
      consecuencia = aceptada
        ? 'El libro volverá a estar disponible.'
        : 'Dejarás de optar al libro.';
    } else if (aceptada) {
      consecuencia = 'Los dos libros volverán a estar disponibles.';
    }

    this.porConfirmar.set({
      titulo: aceptada
        ? `¿Cancelar ${donacion ? 'la donación' : 'el intercambio'}?`
        : `¿Cancelar tu ${nombre}?`,
      texto: `${consecuencia} Avisaremos a ${otra.username}.`,
      boton: 'Sí, cancelar',
      hacer: () =>
        this.enviar(
          oferta,
          this.ofertasService.cancelar(oferta.id),
          aceptada ? 'Intercambio cancelado.' : `Has cancelado tu ${nombre}.`,
        ),
    });
  }

  protected confirmar(): void {
    this.porConfirmar()?.hacer();
    this.porConfirmar.set(null);
  }

  protected rechazar(oferta: OfferItem): void {
    this.enviar(oferta, this.ofertasService.rechazar(oferta.id), 'Oferta rechazada.');
  }

  protected confirmarEntrega(oferta: OfferItem): void {
    if (this.ocupado()) return;
    this.ocupado.set(oferta.id);

    this.ofertasService.confirmarEntrega(oferta.id).subscribe({
      next: (res: any) => {
        this.ocupado.set(null);
        const actualizada: OfferItem = res?.data ?? res ?? oferta;

        if (actualizada.status === 'completed') {
          this.avisos.exito('¡Intercambio completado! Ya puedes valorar al usuario.');
          this.abrirModalValoracion(actualizada);
        } else {
          this.avisos.exito('Entrega confirmada. Esperando a la otra persona.');
        }

        this.cargar();
      },
      error: (err) => {
        this.ocupado.set(null);
        this.avisos.error(err?.error?.message ?? 'No se pudo confirmar la entrega.');
      },
    });
  }

  private enviar(oferta: OfferItem, peticion: Observable<unknown>, exito: string): void {
    if (this.ocupado()) return;
    this.ocupado.set(oferta.id);

    peticion.subscribe({
      next: () => {
        this.ocupado.set(null);
        this.avisos.exito(exito);
        this.cargar();
      },
      error: (err) => {
        this.ocupado.set(null);
        this.avisos.error(err?.error?.message ?? 'No se ha podido completar la acción.');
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
          this.cargar();
        },
        error: (err) => {
          this.enviandoValoracion.set(false);
          this.avisos.error(err?.error?.message ?? 'No se pudo guardar la valoración.');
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
          this.cargar();
        },
        error: (err) => {
          this.enviandoContraoferta.set(false);
          this.avisos.error(err?.error?.message ?? 'No se pudo enviar la contraoferta.');
        },
      });
  }
}
