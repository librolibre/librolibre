import { Component, computed, input, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Libro } from '../../interfaces/libro';

@Component({
  imports: [RouterLink],
  selector: 'app-libro-card',
  styleUrl: './libro-card.css',
  templateUrl: './libro-card.html',
})
export class LibroCard {
  libro = input.required<Libro>();
  protected readonly portadaRota = signal(false);
  protected readonly distancia = computed(() => {
    const km = this.libro().distanciaKm;
    if (km == null) return '';
    return km < 1 ? 'a menos de 1 km' : `a ${km.toFixed(1).replace('.', ',')} km`;
  });
}
