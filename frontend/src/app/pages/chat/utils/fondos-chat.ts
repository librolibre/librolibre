import * as heroPatterns from 'hero-patterns';

export interface FondoChat {
  id: string;
  nombre: string;
  grupo: 'color' | 'degradado' | 'patron';
  css: string;
}

const BASE = '#e8eae5';
const CREMA = '#f3efe4';
const VERDE = '#628b4f';
const NARANJA = '#c97343';

const LIBRO_SVG =
  "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='48' height='48' viewBox='0 0 48 48'%3E" +
  "%3Cg fill='none' stroke='%23628b4f' stroke-opacity='0.22' stroke-width='1.5' stroke-linejoin='round'%3E" +
  "%3Cpath d='M10 14h9a3 3 0 0 1 3 3v15a2 2 0 0 0-2-2H10z'/%3E" +
  "%3Cpath d='M38 14h-9a3 3 0 0 0-3 3v15a2 2 0 0 1 2-2h10z'/%3E" +
  "%3C/g%3E%3C/svg%3E\")";

const TINTES = [
  { dibujo: VERDE, opacidad: 0.12, fondo: CREMA },
  { dibujo: VERDE, opacidad: 0.1, fondo: BASE },
  { dibujo: NARANJA, opacidad: 0.09, fondo: CREMA },
  { dibujo: VERDE, opacidad: 0.12, fondo: '#dde6ec' },
];

type DibujarPatron = (color: string, opacidad: number) => string;

function nombreLegible(clave: string): string {
  return clave.replace(/([a-z])([A-Z0-9])/g, '$1 $2').replace(/^./, (letra) => letra.toUpperCase());
}

const PATRONES_HERO: FondoChat[] = Object.entries(heroPatterns as Record<string, unknown>)
  .filter((entrada): entrada is [string, DibujarPatron] => typeof entrada[1] === 'function')
  .map(([clave, dibujar], i) => {
    const tinte = TINTES[i % TINTES.length];
    return {
      id: `hero-${clave}`,
      nombre: nombreLegible(clave),
      grupo: 'patron' as const,
      css: `${dibujar(tinte.dibujo, tinte.opacidad)}, ${tinte.fondo}`,
    };
  });

export const FONDOS_CHAT: FondoChat[] = [
  // Colours
  { id: 'predeterminado', nombre: 'Predeterminado', grupo: 'color', css: BASE },
  { id: 'crema', nombre: 'Crema', grupo: 'color', css: CREMA },
  { id: 'salvia', nombre: 'Salvia', grupo: 'color', css: '#dbe5d4' },
  { id: 'arena', nombre: 'Arena', grupo: 'color', css: '#efe4d6' },
  { id: 'niebla', nombre: 'Niebla', grupo: 'color', css: '#dde6ec' },

  // Gradients
  { id: 'bosque', nombre: 'Bosque', grupo: 'degradado', css: 'linear-gradient(160deg, #dfe8d8, #f3efe4)' },
  { id: 'atardecer', nombre: 'Atardecer', grupo: 'degradado', css: 'linear-gradient(160deg, #f6e3d3, #e9d6e4)' },
  { id: 'mar', nombre: 'Mar', grupo: 'degradado', css: 'linear-gradient(160deg, #d8e6ee, #e6efe4)' },
  { id: 'papel', nombre: 'Papel viejo', grupo: 'degradado', css: 'radial-gradient(circle at 30% 20%, #f7f1e3, #e6dcc6)' },

  // Patterns: ours first, then all of Hero Patterns
  { id: 'libros', nombre: 'Libros', grupo: 'patron', css: `${LIBRO_SVG} 0 0 / 48px 48px, ${BASE}` },
  ...PATRONES_HERO,
];

export const ID_FOTO_PROPIA = 'foto';