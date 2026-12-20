import { Injectable, signal } from '@angular/core';
import { CatalogFilters } from './models';

/**
 * Estado compartido de la búsqueda del buscador superior:
 * la cabecera lo activa al buscar y el catálogo lo apaga cuando llegan los resultados.
 */
@Injectable({ providedIn: 'root' })
export class BusquedaService {
  readonly buscando = signal(false);

  /** Los filtros activos del catálogo (vacío fuera de él), para que las sugerencias cuenten los mismos libros. */
  readonly filtros = signal<CatalogFilters>({});
}
