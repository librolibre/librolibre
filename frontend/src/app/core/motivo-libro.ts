import { BookStatus } from './models';

/** Por qué un libro no se puede ofrecer ahora mismo; null si se puede. */
export const MOTIVO_NO_DISPONIBLE: Record<BookStatus, string | null> = {
  available: null,
  locked: 'Está en una oferta pendiente',
  reserved: 'Reservado en un intercambio aceptado',
  delivered: 'Ya entregado',
  paused: 'En pausa: puedes reactivarlo en tu catálogo',
  hidden: 'Oculto por un administrador',
  withdrawn: 'Retirado',
};
