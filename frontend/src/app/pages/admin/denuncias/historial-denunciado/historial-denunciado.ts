import { DatePipe } from '@angular/common';
import { Component, input } from '@angular/core';
import { ReportHistoryItem, ReportReason } from '../../../../core/models';
import { NOMBRES_ESTADO_DENUNCIA, nombreMotivo } from '../../shared/utils/denuncias-formato';

/** Other reports against the same person: shown inside the report detail. */
@Component({
  selector: 'app-historial-denunciado',
  imports: [DatePipe],
  templateUrl: './historial-denunciado.html',
  styleUrls: ['../../shared/styles/admin-badges.css', './historial-denunciado.css'],
})
export class HistorialDenunciado {
  readonly historial = input.required<ReportHistoryItem[]>();
  readonly motivos = input<ReportReason[]>([]);

  protected readonly nombresEstado = NOMBRES_ESTADO_DENUNCIA;

  protected motivo(codigo: string): string {
    return nombreMotivo(this.motivos(), codigo);
  }
}
