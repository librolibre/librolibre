import { ReportReason, ReportStatus } from '../../../../core/models';

export const NOMBRES_ESTADO_DENUNCIA: Record<ReportStatus, string> = {
  open: 'Abierta',
  valid: 'Válida',
  dismissed: 'Descartada',
};

export function nombreMotivo(motivos: ReportReason[], codigo: string): string {
  return motivos.find((m) => m.code === codigo)?.name ?? codigo;
}