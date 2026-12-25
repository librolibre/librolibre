import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { OfferItem, Paginated } from './models';

@Injectable({ providedIn: 'root' })
export class OfertasService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  getOfertas(inbox: 'received' | 'sent', page = 1): Observable<Paginated<OfferItem>> {
    const params = new HttpParams().set('inbox', inbox).set('page', page);
    return this.http.get<Paginated<OfferItem>>(`${this.api}/offers`, { params });
  }

  aceptar(id: number): Observable<unknown> {
    return this.http.post(`${this.api}/offers/${id}/accept`, {});
  }

  getOfertasPorLibro(bookId: number, page = 1): Observable<Paginated<OfferItem>> {
    const params = new HttpParams()
      .set('inbox', 'received')
      .set('book_id', bookId)
      .set('page', page);

    return this.http.get<Paginated<OfferItem>>(`${this.api}/offers`, { params });
  }

  rechazar(id: number): Observable<unknown> {
    return this.http.post(`${this.api}/offers/${id}/reject`, {});
  }

  cancelar(id: number): Observable<unknown> {
    return this.http.post(`${this.api}/offers/${id}/cancel`, {});
  }

  crearOferta(payload: {
    requested_book_id: number;
    offered_book_id: number | null;
    type: 'trade' | 'donation';
    message?: string | null;
  }): Observable<unknown> {
    return this.http.post(`${this.api}/offers`, payload);
  }

  getOfertasRecibidas(page = 1): Observable<Paginated<OfferItem>> {
    const params = new HttpParams().set('inbox', 'received').set('page', page);
    return this.http.get<Paginated<OfferItem>>(`${this.api}/offers`, { params });
  }

  contraofertar(
    id: number,
    payload: { offered_book_id: number; message?: string | null },
  ): Observable<OfferItem> {
    return this.http.post<OfferItem>(`${this.api}/offers/${id}/counteroffer`, payload);
  }

  getOfertasEnviadas(page = 1): Observable<Paginated<OfferItem>> {
    const params = new HttpParams().set('inbox', 'sent').set('page', page);
    return this.http.get<Paginated<OfferItem>>(`${this.api}/offers`, { params });
  }
}
