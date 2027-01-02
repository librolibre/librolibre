export interface Libro {
  id?: number;
  titulo: string;
  genero: string;
  portada?: string | null;
  autor?: string;
  estado?: string;
  esDonacion?: boolean;
  /** Solo con la sesión iniciada. */
  distanciaKm?: number | null;
}
