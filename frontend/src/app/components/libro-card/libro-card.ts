import { Component, input, signal } from '@angular/core';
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
}
