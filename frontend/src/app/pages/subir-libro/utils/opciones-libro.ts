import { CodigoNombre } from '../../../core/models';

export const FORMATOS: CodigoNombre[] = [
  { code: 'paperback', name: 'Tapa blanda' },
  { code: 'hardcover', name: 'Tapa dura' },
  { code: 'pocket', name: 'Bolsillo' },
  { code: 'other', name: 'Otro' },
];

export const CONSERVACIONES: CodigoNombre[] = [
  { code: 'new', name: 'Nuevo' },
  { code: 'like_new', name: 'Como nuevo' },
  { code: 'very_good', name: 'Muy bueno' },
  { code: 'good', name: 'Bueno' },
  { code: 'acceptable', name: 'Aceptable' },
];