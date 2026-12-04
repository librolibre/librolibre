import { Component, input, output } from '@angular/core';

export interface OpcionFiltro {
  valor: string;
  texto: string;
}

@Component({
  imports: [],
  selector: 'app-admin-filtro',
  styleUrl: './admin-filtro.css',
  templateUrl: './admin-filtro.html',
})
export class AdminFiltro {
  readonly etiqueta = input('Estado');
  readonly textoTodos = input('Todos');
  readonly opciones = input.required<OpcionFiltro[]>();
  readonly cambiar = output<string>();
}
