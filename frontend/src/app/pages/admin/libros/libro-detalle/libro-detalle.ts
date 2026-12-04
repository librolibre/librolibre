import { DatePipe } from '@angular/common';
import { Component, input, output, signal } from '@angular/core';
import { AdminBook } from '../../../../core/models';
import { AdminAvatar } from '../../shared/admin-avatar/admin-avatar';
import {
  NOMBRES_CONSERVACION,
  NOMBRES_DEFECTO,
  NOMBRES_ESTADO_LIBRO,
  NOMBRES_FORMATO,
  NOMBRES_IDIOMA,
  traducir,
} from '../../shared/utils/admin-formato';

@Component({
  selector: 'app-libro-detalle',
  imports: [AdminAvatar, DatePipe],
  templateUrl: './libro-detalle.html',
  styleUrls: ['../../shared/styles/admin-panel.css', './libro-detalle.css'],
})
export class LibroDetalle {
  readonly libro = input.required<AdminBook>();
  readonly cerrar = output<void>();
  readonly accion = output<'ocultar' | 'restaurar'>();

  protected readonly estado = NOMBRES_ESTADO_LIBRO;
  protected readonly conservacion = (codigo: string) => traducir(NOMBRES_CONSERVACION, codigo);
  protected readonly formato = (codigo: string) => traducir(NOMBRES_FORMATO, codigo);
  protected readonly defecto = (codigo: string) => traducir(NOMBRES_DEFECTO, codigo);
  protected readonly idioma = (codigo: string) => traducir(NOMBRES_IDIOMA, codigo);

  private readonly imagenesRotas = signal(new Set<string>());

  protected imagenVisible(url: string | null): boolean {
    return !!url && !this.imagenesRotas().has(url);
  }

  protected marcarImagenRota(url: string | null): void {
    if (url) {
      this.imagenesRotas.update((rotas) => new Set(rotas).add(url));
    }
  }
}
