import { Component, input } from '@angular/core';

/**
 * Spinner de carga reutilizable.
 * Toma el color del texto que lo rodea (currentColor) salvo que se indique otro.
 *
 * Uso: <app-spinner />  ·  <app-spinner [size]="32" color="var(--verde)" label="Cargando libros" />
 */
@Component({
  selector: 'app-spinner',
  templateUrl: './spinner.html',
  styleUrl: './spinner.css',
  host: {
    role: 'status',
    '[attr.aria-label]': 'label()',
    '[style.--spinner-size.px]': 'size()',
    '[style.--spinner-color]': 'color()',
  },
})
export class Spinner {
  /** Diámetro en píxeles. */
  readonly size = input(20);
  /** Color del arco (cualquier valor CSS). */
  readonly color = input('currentColor');
  /** Texto para lectores de pantalla. */
  readonly label = input('Cargando');
}
