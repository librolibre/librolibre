import { Injectable, signal } from '@angular/core';

/**
 * Estado compartido de la búsqueda del buscador superior:
 * la cabecera lo activa al buscar y el catálogo lo apaga cuando llegan los resultados.
 */
@Injectable({ providedIn: 'root' })
export class BusquedaService {
  readonly buscando = signal(false);
}
