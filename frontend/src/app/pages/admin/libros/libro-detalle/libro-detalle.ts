import { DatePipe } from '@angular/common';
import { Component, input, output, signal } from '@angular/core';
import { AdminBook } from '../../../../core/models';
import { AdminAvatar } from '../../shared/admin-avatar/admin-avatar';
import {
  NOMBRES_ESTADO_LIBRO,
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
