import { DatePipe } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { forkJoin } from 'rxjs';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { PerfilNav } from '../../components/perfil-nav/perfil-nav';
import { AuthService } from '../../core/auth.service';
import { AvisoService } from '../../core/aviso.service';
import { OfferItem, PublicRating } from '../../core/models';
import { OfertasService } from '../../core/ofertas.service';
import { PerfilService } from '../../core/perfil.service';

@Component({
  selector: 'app-valoraciones',
  imports: [DatePipe, FormsModule, HeaderComponent, Footer, PerfilNav],
  templateUrl: './valoraciones-component.html',
  styleUrl: './valoraciones-component.css',
})
export class ValoracionesComponent implements OnInit {
  private readonly perfilService = inject(PerfilService);
  private readonly ofertasService = inject(OfertasService);
  private readonly avisos = inject(AvisoService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  protected readonly auth = inject(AuthService);

  protected readonly ofertaValorable = signal<OfferItem | null>(null);

  protected readonly valoraciones = signal<PublicRating[]>([]);
  protected readonly cargando = signal(true);
  protected readonly error = signal<string | null>(null);
  protected readonly paginaActual = signal(1);
  protected readonly totalPaginas = signal(1);
  protected readonly totalValoraciones = signal(0);

  protected readonly filasFalsas = [1, 2, 3];
  protected readonly estrellasArray = [1, 2, 3, 4, 5];

  protected readonly modalAbierto = signal(false);
  protected readonly puntuacion = signal(5);
  protected readonly comentario = signal('');
  protected readonly enviando = signal(false);

  protected readonly ofertasValorables = signal<OfferItem[]>([]);
  protected readonly ofertaSeleccionadaId = signal<number | null>(null);
  protected readonly cargandoTrueques = signal(false);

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
      this.cargar(1);
    });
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

    if (!this.esPropio()) {
      this.buscarOfertaValorable(userId);
    }
  }

  protected cambiarPagina(pagina: number): void {
    if (pagina < 1 || pagina > this.totalPaginas()) return;
    this.cargar(pagina);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  protected abrirModalValoracion(): void {
    if (!this.auth.user()) {
      this.router.navigate(['/login']);
      return;
    }
    this.puntuacion.set(5);
    this.comentario.set('');

    const lista = this.ofertasValorables();
    this.ofertaSeleccionadaId.set(lista.length === 1 ? lista[0].id : null);
    this.modalAbierto.set(true);
  }

  protected cerrarModal(): void {
    if (this.enviando()) return;
    this.modalAbierto.set(false);
  }

  protected enviarValoracion(): void {
    const ofertaId = this.ofertaSeleccionadaId();
    if (!ofertaId || this.enviando()) return;

    this.enviando.set(true);

    this.perfilService
      .crearValoracion(ofertaId, {
        score: this.puntuacion(),
        comment: this.comentario().trim() || null,
      })
      .subscribe({
        next: () => {
          this.enviando.set(false);
          this.modalAbierto.set(false);
          this.ofertaSeleccionadaId.set(null);
          this.avisos.exito('¡Gracias por tu valoración!');
          this.cargar(1);
        },
        error: (err) => {
          this.enviando.set(false);
          this.avisos.error(err?.error?.message ?? 'No se pudo guardar la valoración.');
        },
      });
  }

  private buscarOfertaValorable(userId: number): void {
    this.ofertasValorables.set([]);
    this.ofertaSeleccionadaId.set(null);
    if (!this.auth.user() || this.esPropio()) return;

    this.cargandoTrueques.set(true);

    forkJoin({
      recibidas: this.ofertasService.getOfertas('received'),
      enviadas: this.ofertasService.getOfertas('sent'),
    }).subscribe({
      next: ({ recibidas, enviadas }) => {
        const todas = [...recibidas.data, ...enviadas.data];
        const encontradas = todas.filter(
          (o) => o.can_rate && (o.requester?.id === userId || o.owner?.id === userId),
        );
        this.ofertasValorables.set(encontradas);
        this.cargandoTrueques.set(false);
      },
      error: () => {
        this.cargandoTrueques.set(false);
      },
    });
  }
}
