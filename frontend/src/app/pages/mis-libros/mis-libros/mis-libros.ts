import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { Footer } from '../../../components/footer/footer';
import { HeaderComponent } from '../../../components/header/header';
import { PerfilNav } from '../../../components/perfil-nav/perfil-nav';
import { AuthService } from '../../../core/auth.service';
import { AvisoService } from '../../../core/aviso.service';
import { LibrosService } from '../../../core/libros.service';
import { AdminBook, BookStatus, OfferItem } from '../../../core/models';
import { MAX_OFERTAS_POR_LIBRO, OfertasService } from '../../../core/ofertas.service';
import { AdminAviso } from '../../admin/shared/admin-aviso/admin-aviso';
import { ModalMotivo } from '../../admin/shared/modal-motivo/modal-motivo';
import { MOTIVO_NO_DISPONIBLE } from '../../../core/motivo-libro';
import { NOMBRES_ESTADO_LIBRO } from '../../admin/shared/utils/admin-formato';

type Pestana = 'catalogo' | 'historial';

const ESTADOS_HISTORIAL: BookStatus[] = ['delivered'];

const ESTADOS_RETIRABLES: BookStatus[] = ['available', 'paused', 'hidden'];

@Component({
  selector: 'app-mis-libros',
  imports: [RouterLink, DatePipe, HeaderComponent, Footer, PerfilNav, ModalMotivo, AdminAviso],
  templateUrl: './mis-libros.html',
  styleUrl: './mis-libros.css',
})
export class MisLibros {
  protected readonly auth = inject(AuthService);
  private readonly librosService = inject(LibrosService);
  private readonly avisos = inject(AvisoService);

  protected readonly todos = signal<AdminBook[]>([]);
  protected readonly cargando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly pestana = signal<Pestana>('catalogo');

  protected readonly enCatalogo = computed(() =>
    this.todos().filter((libro) => !ESTADOS_HISTORIAL.includes(libro.status)),
  );
  protected readonly enHistorial = computed(() =>
    this.todos().filter((libro) => ESTADOS_HISTORIAL.includes(libro.status)),
  );
  protected readonly visibles = computed(() =>
    this.pestana() === 'catalogo' ? this.enCatalogo() : this.enHistorial(),
  );

  protected readonly ocupado = signal<number | null>(null);
  protected readonly aRetirar = signal<AdminBook | null>(null);
  protected readonly errorRetirar = signal<string | null>(null);

  protected readonly nombresEstado = NOMBRES_ESTADO_LIBRO;
  protected readonly motivos = MOTIVO_NO_DISPONIBLE;
  protected readonly filasFalsas = [1, 2, 3, 4];

  private readonly ofertasService = inject(OfertasService);
  protected readonly conteoOfertas = signal<Record<number, number>>({});
  private readonly enviadas = signal<OfferItem[]>([]);
  protected readonly maxOfertas = MAX_OFERTAS_POR_LIBRO;

  private readonly route = inject(ActivatedRoute);
  protected readonly routeUserId = signal<number | null>(null);
  protected readonly esPropio = computed(
    () => !this.routeUserId() || this.routeUserId() === this.auth.user()?.id,
  );

  protected cargar(conEsqueleto = true): void {
    if (conEsqueleto) {
      this.cargando.set(true);
    }
    this.error.set(null);

    const peticion = this.esPropio()
      ? this.librosService.misLibros(1, '', 100)
      : this.librosService.librosDeUsuario(this.routeUserId()!);

    peticion.subscribe({
      next: (respuesta) => {
        this.todos.set(respuesta.data);
        this.cargando.set(false);
        if (this.esPropio()) {
          this.cargarConteoOfertas();
        }
      },
      error: () => {
        this.error.set(
          this.esPropio()
            ? 'No se han podido cargar tus libros.'
            : 'No se han podido cargar los libros de este usuario.',
        );
        this.cargando.set(false);
      },
    });
  }

  ngOnInit(): void {
    this.route.paramMap.subscribe((params) => {
      const idParam = params.get('id');
      this.routeUserId.set(idParam ? Number(idParam) : null);
      this.cargar();
    });
  }

  protected imagen(libro: AdminBook): string | null {
    return libro.photos[0]?.url ?? libro.cover_url;
  }

  protected puedeRetirar(libro: AdminBook): boolean {
    return ESTADOS_RETIRABLES.includes(libro.status);
  }

  protected pausar(libro: AdminBook): void {
    this.ejecutar(
      libro,
      this.librosService.pausar(libro.id),
      `«${libro.title}» está en pausa: no recibirá solicitudes.`,
    );
  }

  protected reactivar(libro: AdminBook): void {
    this.ejecutar(
      libro,
      this.librosService.reactivar(libro.id),
      `«${libro.title}» vuelve a estar disponible.`,
    );
  }

  private cargarConteoOfertas(): void {
    this.ofertasService.contarRecibidasPorLibro().subscribe({
      next: (conteo) => this.conteoOfertas.set(conteo),
    });
    this.ofertasService.getEnviadasAbiertas().subscribe({
      next: (enviadas) => this.enviadas.set(enviadas),
    });
  }

  /** En cuántas ofertas mías está este libro. */
  protected enviadasCon(bookId: number): number {
    return this.enviadas().filter((o) => o.offered_book?.id === bookId).length;
  }

  protected ofertasDeLibro(bookId: number): number {
    return this.conteoOfertas()[bookId] ?? 0;
  }

  protected pedirRetirar(libro: AdminBook): void {
    this.errorRetirar.set(null);
    this.aRetirar.set(libro);
  }

  protected confirmarRetirar(): void {
    const libro = this.aRetirar();
    if (!libro || this.ocupado()) {
      return;
    }
    this.ocupado.set(libro.id);
    this.errorRetirar.set(null);

    this.librosService.retirar(libro.id).subscribe({
      next: () => {
        this.ocupado.set(null);
        this.aRetirar.set(null);
        this.avisos.exito(`«${libro.title}» se ha retirado.`);
        this.cargar(false);
      },
      error: (err: HttpErrorResponse) => {
        this.ocupado.set(null);
        this.errorRetirar.set(err.error?.message ?? 'No se ha podido retirar el libro.');
      },
    });
  }

  private ejecutar(libro: AdminBook, peticion: Observable<unknown>, mensaje: string): void {
    if (this.ocupado()) {
      return;
    }
    this.ocupado.set(libro.id);

    peticion.subscribe({
      next: () => {
        this.ocupado.set(null);
        this.avisos.exito(mensaje);
        this.cargar(false);
      },
      error: (err: HttpErrorResponse) => {
        this.ocupado.set(null);
        this.avisos.error(err.error?.message ?? 'No se ha podido completar la acción.');
      },
    });
  }
}
