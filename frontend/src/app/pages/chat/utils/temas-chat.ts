export type IdTema = 'original' | 'verde' | 'naranja' | 'azul' | 'rosa' | 'arena';

export interface TemaChat {
  miaFondo: string;
  miaBorde: string;
  miaTexto: string;
  suyaFondo: string;
  suyaTexto: string;
  acento: string;
}

export const TEMAS_CHAT: Record<IdTema, TemaChat> = {
  original: {
    miaFondo: '#d6e0d2',
    miaBorde: 'var(--verde)',
    miaTexto: '#232427',
    suyaFondo: '#232427',
    suyaTexto: '#ffffff',
    acento: 'var(--naranja)',
  },
  
  verde: {
    miaFondo: '#d6e0d2',
    miaBorde: 'var(--verde)',
    miaTexto: '#232427',
    suyaFondo: '#24321f',
    suyaTexto: '#ffffff',
    acento: 'var(--verde)',
  },
  naranja: {
    miaFondo: '#f6dfcf',
    miaBorde: 'var(--naranja)',
    miaTexto: '#2b211b',
    suyaFondo: '#3a2a22',
    suyaTexto: '#ffffff',
    acento: 'var(--naranja)',
  },
  azul: {
    miaFondo: '#d6e4ee',
    miaBorde: '#4f7d9c',
    miaTexto: '#1d2830',
    suyaFondo: '#22303a',
    suyaTexto: '#ffffff',
    acento: '#4f7d9c',
  },
  rosa: {
    miaFondo: '#f0dbe4',
    miaBorde: '#b0617f',
    miaTexto: '#2e1f26',
    suyaFondo: '#3a2530',
    suyaTexto: '#ffffff',
    acento: '#b0617f',
  },
  arena: {
    miaFondo: '#efe4d2',
    miaBorde: '#a3814f',
    miaTexto: '#2b251c',
    suyaFondo: '#2f2a22',
    suyaTexto: '#ffffff',
    acento: '#a3814f',
  },
};