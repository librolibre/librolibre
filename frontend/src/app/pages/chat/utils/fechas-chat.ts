const UN_DIA = 24 * 60 * 60 * 1000;

function diasEntre(fecha: Date, hoy: Date): number {
  const inicio = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
  return Math.round((inicio(hoy) - inicio(fecha)) / UN_DIA);
}

function capitalizar(texto: string): string {
  return texto.charAt(0).toUpperCase() + texto.slice(1);
}


export function hora(iso: string): string {
  return new Date(iso).toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' });
}


export function etiquetaDia(iso: string, hoy = new Date()): string {
  const fecha = new Date(iso);
  const dias = diasEntre(fecha, hoy);
  if (dias === 0) return 'Hoy';
  if (dias === 1) return 'Ayer';
  if (dias < 7) return capitalizar(fecha.toLocaleDateString('es-ES', { weekday: 'long' }));
  return fecha.toLocaleDateString('es-ES', {
    day: 'numeric',
    month: 'short',
    year: fecha.getFullYear() === hoy.getFullYear() ? undefined : 'numeric',
  });
}

export function horaLista(iso: string, hoy = new Date()): string {
  const fecha = new Date(iso);
  const dias = diasEntre(fecha, hoy);
  if (dias === 0) return hora(iso);
  if (dias === 1) return 'Ayer';
  if (dias < 7) return capitalizar(fecha.toLocaleDateString('es-ES', { weekday: 'short' })).replace('.', '');
  return fecha.toLocaleDateString('es-ES', { day: 'numeric', month: 'short' }).replace('.', '');
}

export function mismoDia(a: string, b: string): boolean {
  return diasEntre(new Date(a), new Date(b)) === 0;
}