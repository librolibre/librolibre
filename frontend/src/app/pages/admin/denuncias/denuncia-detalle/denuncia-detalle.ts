import { DatePipe } from '@angular/common';
import { Component, effect, inject, input, output, signal } from '@angular/core';
import { AdminService } from '../../../../core/admin.service';
import { AdminReport, ReportReason } from '../../../../core/models';
import { AdminAvatar } from '../../shared/admin-avatar/admin-avatar';
import { NOMBRES_ESTADO_DENUNCIA, nombreMotivo } from '../../shared/utils/denuncias-formato';
import { HistorialDenunciado } from '../historial-denunciado/historial-denunciado';
import { ChatDenuncia } from '../chat-denuncia/chat-denuncia';

export type AccionDenuncia = 'validar' | 'descartar';

@Component({
  selector: 'app-denuncia-detalle',
  imports: [DatePipe, AdminAvatar, HistorialDenunciado, ChatDenuncia],
  templateUrl: './denuncia-detalle.html',
  styleUrls: [
    '../../shared/styles/admin-panel.css',
    '../../shared/styles/admin-badges.css',
    './denuncia-detalle.css',
  ],
})
export class DenunciaDetalle {
  readonly denuncia = input.required<AdminReport>();
  readonly motivos = input<ReportReason[]>([]);

  readonly cerrar = output<void>();
  readonly accion = output<AccionDenuncia>();

  private readonly admin = inject(AdminService);

  protected readonly detalle = signal<AdminReport | null>(null);
  protected readonly cargando = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly nombresEstado = NOMBRES_ESTADO_DENUNCIA;
  protected readonly maxStrikes = 3;
  protected readonly viendoChat = signal(false);

  constructor() {
    effect((onCleanup) => {
      const id = this.denuncia().id;
      this.cargando.set(true);
      this.error.set(null);

      const peticion = this.admin.getReport(id).subscribe({
        next: (detalle) => {
          this.detalle.set(detalle);
          this.cargando.set(false);
        },
        error: () => {
          this.error.set('No se ha podido cargar el historial.');
          this.cargando.set(false);
        },
      });

      onCleanup(() => peticion.unsubscribe());
    });
  }

  protected motivo(codigo: string): string {
    return nombreMotivo(this.motivos(), codigo);
  }
}
