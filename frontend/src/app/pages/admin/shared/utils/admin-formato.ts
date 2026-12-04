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

export function traducir(nombres: Record<string, string>, codigo: string): string {
  return nombres[codigo] ?? codigo;
}

export const NOMBRES_CONSERVACION: Record<string, string> = {
  new: 'Nuevo',
  like_new: 'Como nuevo',
  very_good: 'Muy bueno',
  good: 'Bueno',
  acceptable: 'Aceptable',
};

export const NOMBRES_FORMATO: Record<string, string> = {
  paperback: 'Tapa blanda',
  hardcover: 'Tapa dura',
  pocket: 'Bolsillo',
  other: 'Otro',
};

export const NOMBRES_DEFECTO: Record<string, string> = {
  underlining: 'Subrayado o resaltado',
};

export const NOMBRES_IDIOMA: Record<string, string> = {
  de: 'Alemán',
  ca: 'Catalán',
  es: 'Español',
  eu: 'Euskera',
  fr: 'Francés',
  gl: 'Gallego',
  en: 'Inglés',
  it: 'Italiano',
  pt: 'Portugués',
};