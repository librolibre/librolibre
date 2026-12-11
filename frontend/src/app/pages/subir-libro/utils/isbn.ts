export function limpiarIsbn(texto: string): string {
  return texto.replace(/[\s-]/g, '').toUpperCase();
}


export function esIsbnValido(isbn: string): boolean {
  if (/^0+$/.test(isbn)) {
    return false; 
  }

  if (/^\d{9}[\dX]$/.test(isbn)) {
    let suma = 0;
    for (let i = 0; i < 10; i++) {
      const valor = isbn[i] === 'X' ? 10 : Number(isbn[i]);
      suma += valor * (10 - i);
    }
    return suma % 11 === 0;
  }

  if (/^97[89]\d{10}$/.test(isbn)) {
    let suma = 0;
    for (let i = 0; i < 13; i++) {
      suma += Number(isbn[i]) * (i % 2 === 0 ? 1 : 3);
    }
    return suma % 10 === 0;
  }

  return false;
}