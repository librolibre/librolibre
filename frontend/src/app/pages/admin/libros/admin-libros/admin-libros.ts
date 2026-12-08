import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { AdminService } from '../../../../core/admin.service';
import { AvisoService } from '../../../../core/aviso.service';
import { AdminBook, BookStatus, Paginated } from '../../../../core/models';
import { AdminAvatar } from '../../shared/admin-avatar/admin-avatar';
import { AdminBuscador } from '../../shared/admin-buscador/admin-buscador';
import { AdminFiltro, OpcionFiltro } from '../../shared/admin-filtro/admin-filtro';
import { NOMBRES_ESTADO_LIBRO } from '../../shared/utils/admin-formato';
import { AdminHeader } from '../../shared/admin-header/admin-header';
import { AdminPaginacion } from '../../shared/admin-paginacion/admin-paginacion';
import { ModalMotivo } from '../../shared/modal-motivo/modal-motivo';
import { LibroDetalle } from '../libro-detalle/libro-detalle';

@Component({
  selector: 'app-admin-libros',
  imports: [AdminAvatar, AdminBuscador, AdminFiltro, AdminHeader, AdminPaginacion, LibroDetalle, DatePipe, ModalMotivo],
  templateUrl: './admin-libros.html',
  styleUrls: ['../../shared/styles/admin-pagina.css', './admin-libros.css'],
})
export class AdminLibros {
  private readonly admin = inject(AdminService);
  private readonly avisos = inject(AvisoService);

  protected readonly busqueda = signal('');
  protected readonly estado = signal<BookStatus | ''>('');
  protected readonly pagina = signal(1);

  protected readonly libros = signal<AdminBook[]>([]);
  protected readonly meta = signal<Paginated<AdminBook>['meta'] | null>(null);
  protected readonly cargando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly seleccionado = signal<AdminBook | null>(null);

  protected readonly accion = signal<'ocultar' | 'restaurar' | null>(null);
  protected readonly enviando = signal(false);
  protected readonly errorAccion = signal<string | null>(null);

  protected readonly nombresEstado = NOMBRES_ESTADO_LIBRO;
  protected readonly estados: OpcionFiltro[] = Object.entries(NOMBRES_ESTADO_LIBRO).map(
    ([valor, texto]) => ({ valor, texto }),
  );
  private readonly portadasRotas = signal(new Set<string>());
  protected readonly filasFalsas = [1, 2, 3, 4, 5, 6];

  constructor() {
    this.cargar();
  }

  protected cargar(): void {
    this.cargando.set(true);
    this.error.set(null);

    this.admin
      .getBooks({ page: this.pagina(), q: this.busqueda(), status: this.estado() })
      .subscribe({
        next: (respuesta) => {
          this.libros.set(respuesta.data);
          this.meta.set(respuesta.meta);
          this.cargando.set(false);

          // Keep the detail panel in sync after hiding or restoring
          const actual = this.seleccionado();
          if (actual) {
            this.seleccionado.set(respuesta.data.find((l) => l.id === actual.id) ?? null);
          }
        },
        error: () => {
          this.error.set('No se han podido cargar los libros.');
          this.cargando.set(false);
        },
      });
  }

  protected buscar(texto: string): void {
    this.busqueda.set(texto);
    this.pagina.set(1);
    this.cargar();
  }

  protected filtrarEstado(valor: string): void {
    this.estado.set(valor as BookStatus | '');
    this.pagina.set(1);
    this.cargar();
  }

  protected irAPagina(numero: number): void {
    this.pagina.set(numero);
    this.cargar();
  }

  protected seleccionar(libro: AdminBook): void {
    this.seleccionado.set(libro);
  }

  protected cerrarDetalle(): void {
    this.seleccionado.set(null);
  }

  /** Hide asks for a reason; if the copy is reserved, the admin was warned in the modal. */
  protected confirmarAccion(motivo: string): void {
    const libro = this.seleccionado();
    const accion = this.accion();
    if (!libro || !accion) {
      return;
    }

    this.enviando.set(true);
    this.errorAccion.set(null);

    const peticion =
      accion === 'ocultar'
        ? this.admin.hideBook(libro.id, motivo, libro.status === 'reserved')
        : this.admin.restoreBook(libro.id);

    peticion.subscribe({
      next: () => {
        this.enviando.set(false);
        this.avisos.exito(
          accion === 'ocultar'
            ? `«${libro.title}» se ha ocultado correctamente.`
            : `«${libro.title}» se ha restaurado correctamente.`,
        );
        this.accion.set(null);
        this.cargar();
      },
      error: (err: HttpErrorResponse) => {
        this.enviando.set(false);
        this.errorAccion.set(err.error?.message ?? 'No se ha podido completar la acción.');
      },
    });
  }

  protected cancelarAccion(): void {
    this.accion.set(null);
    this.errorAccion.set(null);
  }

  protected portadaVisible(url: string | null): boolean {
    return !!url && !this.portadasRotas().has(url);
  }

  protected marcarPortadaRota(url: string | null): void {
    if (url) {
      this.portadasRotas.update((rotas) => new Set(rotas).add(url));
    }
  }
}