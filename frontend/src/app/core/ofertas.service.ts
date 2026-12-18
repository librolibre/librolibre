import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { OfferItem, Paginated } from './models';

@Injectable({ providedIn: 'root' })
export class OfertasService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  getOfertasPorLibro(bookId: number, page = 1): Observable<Paginated<OfferItem>> {
    const params = new HttpParams()
      .set('inbox', 'received')
      .set('book_id', bookId)
      .set('page', page);

    return this.http.get<Paginated<OfferItem>>(`${this.api}/offers`, { params });
  }
  aceptar(id: number): Observable<unknown> {
    return this.http.post(`${this.api}/offers/${id}/accept`, {});
  }

  rechazar(id: number): Observable<unknown> {
    return this.http.post(`${this.api}/offers/${id}/reject`, {});
  }

  cancelar(id: number): Observable<unknown> {
    return this.http.post(`${this.api}/offers/${id}/cancel`, {});
  }
}
