import { DatePipe } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { combineLatest, forkJoin } from 'rxjs';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { ModalValoracion } from '../../components/modal-valoracion/modal-valoracion';
import { PerfilNav } from '../../components/perfil-nav/perfil-nav';
import { AuthService } from '../../core/auth.service';
import { OfferItem, PublicRating } from '../../core/models';
import { OfertasService } from '../../core/ofertas.service';
import { PerfilService } from '../../core/perfil.service';
import { AdminAviso } from '../admin/shared/admin-aviso/admin-aviso';

@Component({
  selector: 'app-valoraciones',
  imports: [DatePipe, HeaderComponent, Footer, PerfilNav, AdminAviso, ModalValoracion],
  templateUrl: './valoraciones-component.html',
  styleUrl: './valoraciones-component.css',
})
export class ValoracionesComponent implements OnInit {
  private readonly perfilService = inject(PerfilService);
  private readonly ofertasService = inject(OfertasService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  protected readonly auth = inject(AuthService);

  protected readonly valoraciones = signal<PublicRating[]>([]);
  protected readonly cargando = signal(true);
  protected readonly error = signal<string | null>(null);
  protected readonly paginaActual = signal(1);
  protected readonly totalPaginas = signal(1);
  protected readonly totalValoraciones = signal(0);
  protected readonly nombre = signal('');

  protected readonly filasFalsas = [1, 2, 3];
  protected readonly estrellasArray = [1, 2, 3, 4, 5];

  /** Los intercambios que se ofrecen en la ventana de valorar; null si está cerrada. */
  protected readonly aValorar = signal<OfferItem[] | null>(null);

  protected readonly ofertasValorables = signal<OfferItem[]>([]);

  /** La media del usuario del perfil, no la de quien lo mira. */
  protected readonly media = signal<string | null>(null);

  protected readonly paginasDisponibles = computed(() =>
    Array.from({ length: this.totalPaginas() }, (_, i) => i + 1),
  );

  protected readonly routeUserId = signal<number | null>(null);
  protected readonly esPropio = computed(
    () => !this.routeUserId() || this.routeUserId() === this.auth.user()?.id,
  );

  ngOnInit(): void {
    this.route.paramMap.subscribe((params) => {
      const idParam = params.get('id');
      this.routeUserId.set(idParam ? Number(idParam) : null);
      this.ofertasValorables.set([]);
      this.cargar(1);
    });

    // `?valorar=` llega desde la notificación de un intercambio completado
    combineLatest([this.route.paramMap, this.route.queryParamMap]).subscribe(([, query]) =>
      this.buscarOfertasValorables(Number(query.get('valorar'))),
    );
  }

  protected cargar(pagina = 1): void {
    const userId = this.routeUserId() ?? this.auth.user()?.id;
    if (!userId) {
      this.cargando.set(false);
      this.error.set('No se ha podido identificar al usuario.');
      return;
    }

    this.cargando.set(true);
    this.error.set(null);
    this.paginaActual.set(pagina);

    forkJoin({
      usuario: this.perfilService.getUser(userId),
      lista: this.perfilService.getValoraciones(userId, pagina),
    }).subscribe({
      next: ({ usuario, lista }) => {
        this.media.set(usuario.average_rating?.toFixed(1).replace('.', ',') ?? null);
        this.nombre.set(usuario.username);
        this.valoraciones.set(lista.data);
        this.totalValoraciones.set(lista.meta.total);
        this.totalPaginas.set(Math.max(1, lista.meta.last_page));
        this.cargando.set(false);
      },
      error: () => {
        this.error.set('No se han podido cargar las valoraciones.');
        this.cargando.set(false);
      },
    });
  }

  protected cambiarPagina(pagina: number): void {
    if (pagina < 1 || pagina > this.totalPaginas()) return;
    this.cargar(pagina);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  protected cerrarModal(): void {
    this.aValorar.set(null);
    if (this.route.snapshot.queryParamMap.has('valorar')) {
      this.router.navigate([], { relativeTo: this.route, replaceUrl: true });
    }
  }

  protected alValorar(ofertaId: number): void {
    this.cerrarModal();
    this.ofertasValorables.update((lista) => lista.filter(({ id }) => id !== ofertaId));
    this.cargar(1);
  }

  /** Los intercambios completados con esta persona que me faltan por valorar. */
  private buscarOfertasValorables(abrirId: number): void {
    const userId = this.routeUserId();
    if (!this.auth.user() || !userId || this.esPropio()) return;

    this.ofertasService.getTodas('history').subscribe((ofertas) => {
      if (userId !== this.routeUserId()) return;

      this.ofertasValorables.set(
        ofertas.filter(
          (o) =>
            o.status === 'completed' && o.can_rate && [o.requester.id, o.owner.id].includes(userId),
        ),
      );
      const pedida = this.ofertasValorables().find(({ id }) => id === abrirId);
      if (pedida) this.aValorar.set([pedida]);
    });
  }
}
