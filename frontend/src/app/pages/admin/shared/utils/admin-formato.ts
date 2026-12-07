import { BookStatus } from '../../../../core/models';

export function formatearValoracion(media: number | null): string {
    return media ? media.toFixed(1).replace('.', ',') : '—';
}

export function estrellas(puntuacion: number): string {
    const llenas = Math.max(0, Math.min(5, Math.round(puntuacion)));
    return '★'.repeat(llenas) + '☆'.repeat(5 - llenas);
}

export const NOMBRES_ESTADO_LIBRO: Record<BookStatus, string> = {
  available: 'Disponible',
  locked: 'Bloqueado',
  reserved: 'Reservado',
  delivered: 'Entregado',
  paused: 'Pausado',
  hidden: 'Oculto',
  withdrawn: 'Retirado',
};