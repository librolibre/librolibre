import { Message } from '../../../core/models';

export function textoEvento(mensaje: Pick<Message, 'type' | 'payload'>): string {
  const motivo = mensaje.payload?.['reason'];

  switch (mensaje.type) {
    case 'offer_created':
      return 'Solicitud enviada';
    case 'counteroffer':
      return 'Contraoferta: se propone otro libro';
    case 'accepted':
      return '✓ Solicitud aceptada: ya podéis quedar';
    case 'rejected':
      return motivo === 'book_reserved'
        ? 'Solicitud cerrada: el libro se ha reservado en otro intercambio'
        : 'Solicitud rechazada';
    case 'cancelled':
      if (motivo === 'expired') return 'Solicitud caducada: pasaron 3 días sin respuesta';
      if (motivo === 'book_reserved') return 'Solicitud cancelada: el libro ofrecido se ha reservado en otro intercambio';
      return 'Solicitud cancelada';
    case 'delivery_confirmed':
      return 'Entrega confirmada';
    case 'completed':
      return 'Intercambio completado';
    case 'rated':
      return 'Valoración enviada';
    default:
      return mensaje.type;
  }
}