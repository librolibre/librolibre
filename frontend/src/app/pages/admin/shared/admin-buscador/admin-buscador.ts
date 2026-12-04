import { Component, input, output } from '@angular/core';

@Component({
  selector: 'app-admin-buscador',
  templateUrl: './admin-buscador.html',
  styleUrl: './admin-buscador.css',
})
export class AdminBuscador {
  readonly placeholder = input('Buscar');
  readonly buscar = output<string>();

  private temporizador?: ReturnType<typeof setTimeout>;

  protected escribir(texto: string): void {
    clearTimeout(this.temporizador);
    this.temporizador = setTimeout(() => this.buscar.emit(texto.trim()), 300);
  }
}
