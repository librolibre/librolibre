import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { EMPTY, Observable, expand, map, reduce } from 'rxjs';
import { environment } from '../../environments/environment';
import { OfferItem, Paginated } from './models';

/** En cuántas ofertas abiertas puede estar a la vez un mismo libro (RN-07). */
export const MAX_OFERTAS_POR_LIBRO = 10;

type Bandeja = 'received' | 'sent' | 'history';

@Injectable({ providedIn: 'root' })
export class OfertasService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  getOfertas(inbox: 'received' | 'sent' | 'history', page = 1): Observable<Paginated<OfferItem>> {
    const params = new HttpParams().set('inbox', inbox).set('page', page);
    return this.http.get<Paginated<OfferItem>>(`${this.api}/offers`, { params });
  }

  /** Las ofertas de todas las páginas de una bandeja. */
  getTodas(inbox: Bandeja): Observable<OfferItem[]> {
    return this.getOfertas(inbox).pipe(
      expand(({ meta }) =>
        meta.current_page < meta.last_page ? this.getOfertas(inbox, meta.current_page + 1) : EMPTY,
      ),
      reduce<Paginated<OfferItem>, OfferItem[]>((todas, { data }) => [...todas, ...data], []),
    );
  }

  /** Las que he enviado y siguen sin respuesta definitiva: las que cuentan para el límite de cada libro. */
  getEnviadasAbiertas(): Observable<OfferItem[]> {
    return this.getTodas('sent').pipe(
      map((ofertas) => ofertas.filter(({ status }) => status !== 'accepted')),
    );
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

  crearOferta(payload: {
    requested_book_id: number;
    offered_book_id: number | null;
    type: 'trade' | 'donation';
    message?: string | null;
  }): Observable<unknown> {
    return this.http.post(`${this.api}/offers`, payload);
  }

  /** Cuántas ofertas en curso ha recibido cada libro (id del libro → número), de todas las páginas. */
  contarRecibidasPorLibro(): Observable<Record<number, number>> {
    return this.getTodas('received').pipe(
      map((ofertas) => {
        const conteo: Record<number, number> = {};
        for (const { requested_book } of ofertas) {
          conteo[requested_book.id] = (conteo[requested_book.id] ?? 0) + 1;
        }
        return conteo;
      }),
    );
  }

  contraofertar(
    id: number,
    payload: { offered_book_id: number; message?: string | null },
  ): Observable<OfferItem> {
    return this.http.post<OfferItem>(`${this.api}/offers/${id}/counteroffer`, payload);
  }

  confirmarEntrega(id: number): Observable<OfferItem> {
    return this.http.post<OfferItem>(`${this.api}/offers/${id}/confirm-delivery`, {});
  }
}
