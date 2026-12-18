import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from '../../environments/environment';
import { AdminBook, ApiData, BookInput, BookStatus, IsbnLookup, Paginated } from './models';

@Injectable({ providedIn: 'root' })
export class LibrosService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  publicar(libro: BookInput): Observable<AdminBook> {
    return this.http
      .post<ApiData<AdminBook>>(`${this.api}/books`, libro)
      .pipe(map((respuesta) => respuesta.data));
  }

  subirFotos(libroId: number, archivos: File[]): Observable<AdminBook> {
    const datos = new FormData();
    archivos.forEach((archivo) => datos.append('photos[]', archivo));

    return this.http
      .post<ApiData<AdminBook>>(`${this.api}/books/${libroId}/photos`, datos)
      .pipe(map((respuesta) => respuesta.data));
  }

  buscarPorIsbn(isbn: string): Observable<IsbnLookup> {
    return this.http.get<IsbnLookup>(`${this.api}/isbn/${encodeURIComponent(isbn)}`);
  }

  misLibros(
    pagina = 1,
    estado: BookStatus | '' = '',
    porPagina = 20,
  ): Observable<Paginated<AdminBook>> {
    let params = new HttpParams().set('page', pagina).set('per_page', porPagina);
    if (estado) {
      params = params.set('status', estado);
    }
    return this.http.get<Paginated<AdminBook>>(`${this.api}/me/books`, { params });
  }

  retirar(libroId: number): Observable<unknown> {
    return this.http.delete(`${this.api}/books/${libroId}`);
  }

  pausar(libroId: number): Observable<unknown> {
    return this.http.post(`${this.api}/books/${libroId}/pause`, {});
  }

  reactivar(libroId: number): Observable<unknown> {
    return this.http.post(`${this.api}/books/${libroId}/resume`, {});
  }

  obtener(libroId: number): Observable<AdminBook> {
    return this.http
      .get<ApiData<AdminBook>>(`${this.api}/books/${libroId}`)
      .pipe(map((respuesta) => respuesta.data));
  }

  editar(libroId: number, libro: BookInput): Observable<AdminBook> {
    return this.http
      .put<ApiData<AdminBook>>(`${this.api}/books/${libroId}`, libro)
      .pipe(map((respuesta) => respuesta.data));
  }

  borrarFoto(libroId: number, fotoId: number): Observable<unknown> {
    return this.http.delete(`${this.api}/books/${libroId}/photos/${fotoId}`);
  }

  librosDeUsuario(userId: number, page = 1, perPage = 100): Observable<Paginated<AdminBook>> {
    const params = new HttpParams().set('page', page).set('per_page', perPage);

    return this.http.get<Paginated<AdminBook>>(`${this.api}/users/${userId}/books`, { params });
  }
}
