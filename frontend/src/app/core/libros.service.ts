import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from '../../environments/environment';
import { AdminBook, ApiData, BookInput, IsbnLookup } from './models';

/** The logged-in user's own books (My books in the API docs) and the ISBN lookup. */
@Injectable({ providedIn: 'root' })
export class LibrosService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  publicar(libro: BookInput): Observable<AdminBook> {
    return this.http
      .post<ApiData<AdminBook>>(`${this.api}/books`, libro)
      .pipe(map((respuesta) => respuesta.data));
  }

  /** Multipart upload: max 5 photos per book in total, JPG or PNG, 2 MB each. */
  subirFotos(libroId: number, archivos: File[]): Observable<AdminBook> {
    const datos = new FormData();
    archivos.forEach((archivo) => datos.append('photos[]', archivo));

    return this.http
      .post<ApiData<AdminBook>>(`${this.api}/books/${libroId}/photos`, datos)
      .pipe(map((respuesta) => respuesta.data));
  }

  /** Open Library through the back (cached). `found: false` if it does not exist. */
  buscarPorIsbn(isbn: string): Observable<IsbnLookup> {
    return this.http.get<IsbnLookup>(`${this.api}/isbn/${encodeURIComponent(isbn)}`);
  }
}