import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from '../../environments/environment';
import { AdminBook, ApiData, BookInput } from './models';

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
}