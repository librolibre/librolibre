import { DatePipe } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { ActivatedRoute } from '@angular/router';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { PerfilNav } from '../../components/perfil-nav/perfil-nav';
import { AuthService } from '../../core/auth.service';
import { PublicRating } from '../../core/models';
import { PerfilService } from '../../core/perfil.service';

@Component({
  selector: 'app-valoraciones',
  imports: [DatePipe, HeaderComponent, Footer, PerfilNav],
  templateUrl: './valoraciones-component.html',
  styleUrl: './valoraciones-component.css',
})
export class ValoracionesComponent implements OnInit {
  private readonly perfilService = inject(PerfilService);
  protected readonly auth = inject(AuthService);

  protected readonly valoraciones = signal<PublicRating[]>([]);
  protected readonly cargando = signal(true);
  protected readonly error = signal<string | null>(null);
  protected readonly paginaActual = signal(1);
  protected readonly totalPaginas = signal(1);
  protected readonly totalValoraciones = signal(0);

  protected readonly filasFalsas = [1, 2, 3];
  protected readonly estrellasArray = [1, 2, 3, 4, 5];

  protected readonly media = computed(() => {
    const avg = this.auth.user()?.average_rating;
    return avg !== null && avg !== undefined ? avg.toFixed(1).replace('.', ',') : null;
  });

  protected readonly paginasDisponibles = computed(() =>
    Array.from({ length: this.totalPaginas() }, (_, i) => i + 1),
  );

  private readonly route = inject(ActivatedRoute);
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

    this.perfilService.getValoraciones(userId, pagina).subscribe({
      next: (res) => {
        this.valoraciones.set(res.data);
        this.totalValoraciones.set(res.meta.total);
        this.totalPaginas.set(Math.max(1, res.meta.last_page));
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
}
