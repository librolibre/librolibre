import { Injectable, signal } from '@angular/core';

export interface Aviso {
  texto: string;
  tipo: 'exito' | 'error';
}

/** Short message after an action ("Cuenta suspendida correctamente"). Shown by <app-admin-aviso>. */
@Injectable({ providedIn: 'root' })
export class AvisoService {
  readonly actual = signal<Aviso | null>(null);
  private temporizador?: ReturnType<typeof setTimeout>;

  exito(texto: string): void {
    this.mostrar({ texto, tipo: 'exito' });
  }

  error(texto: string): void {
    this.mostrar({ texto, tipo: 'error' });
  }

  private mostrar(aviso: Aviso): void {
    this.actual.set(aviso);
    clearTimeout(this.temporizador);
    this.temporizador = setTimeout(() => this.actual.set(null), 4000);
  }
}