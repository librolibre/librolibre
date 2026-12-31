import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { EMPTY, Observable, expand, map, reduce } from 'rxjs';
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

  /** Cuántas ofertas en curso ha recibido cada libro (id del libro → número), de todas las páginas. */
  contarRecibidasPorLibro(): Observable<Record<number, number>> {
    return this.getOfertasRecibidas().pipe(
      expand(({ meta }) =>
        meta.current_page < meta.last_page
          ? this.getOfertasRecibidas(meta.current_page + 1)
          : EMPTY,
      ),
      map((res) => res.data),
      reduce<OfferItem[], Record<number, number>>((conteo, ofertas) => {
        for (const { requested_book } of ofertas) {
          conteo[requested_book.id] = (conteo[requested_book.id] ?? 0) + 1;
        }
        return conteo;
      }, {}),
    );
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

  confirmarEntrega(id: number): Observable<OfferItem> {
    return this.http.post<OfferItem>(`${this.api}/offers/${id}/confirm-delivery`, {});
  }
}
