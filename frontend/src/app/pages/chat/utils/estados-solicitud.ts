import { OfferStatus } from '../../../core/models';

export const NOMBRES_ESTADO_SOLICITUD: Record<OfferStatus, string> = {
  pending: 'Pendiente',
  counteroffer: 'Contraoferta',
  accepted: 'Aceptada',
  rejected: 'Rechazada',
  cancelled: 'Cancelada',
  completed: 'Completada',
};