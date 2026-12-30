import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from '../../environments/environment';
import {
  ApiData,
  BookDetail,
  BookSuggestion,
  BookSuggestions,
  CatalogBook,
  CatalogFilters,
  Category,
  Language,
  MapMarker,
  Paginated,
} from './models';

@Injectable({ providedIn: 'root' })
export class CatalogService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  getBooks(filters: CatalogFilters = {}): Observable<Paginated<CatalogBook>> {
    return this.http.get<Paginated<CatalogBook>>(`${this.api}/catalog`, { params: this.params(filters) });
  }

  /** The 6 titles that best match what is being typed, among the books getBooks() would find with the same filters. */
  autocomplete(q: string, filters: CatalogFilters = {}): Observable<BookSuggestions> {
    return this.http.get<BookSuggestions>(`${this.api}/catalog/autocomplete`, {
      params: this.params({ ...filters, q, page: undefined, sort: undefined }),
    });
  }

  /** The books getBooks() would find whose owner has a location: 200 at most, the nearest first. */
  getMarkers(filters: CatalogFilters = {}): Observable<MapMarker[]> {
    return this.http
      .get<ApiData<MapMarker[]>>(`${this.api}/catalog/map`, { params: this.params(filters) })
      .pipe(map((res) => res.data));
  }

  /** The 7 titles most people have requested, among those that can be requested now. */
  popular(): Observable<BookSuggestion[]> {
    return this.http
      .get<ApiData<BookSuggestion[]>>(`${this.api}/catalog/popular`)
      .pipe(map((res) => res.data));
  }

  private params(filters: CatalogFilters): HttpParams {
    let params = new HttpParams();

    if (filters.page && filters.page > 1) params = params.set('page', filters.page);
    if (filters.q) params = params.set('q', filters.q);
    if (filters.min_condition) params = params.set('min_condition', filters.min_condition);
    if (filters.is_donation) params = params.set('is_donation', '1');
    if (filters.max_distance) params = params.set('max_distance', filters.max_distance);
    if (filters.sort) params = params.set('sort', filters.sort);
    if (filters.has_defects !== undefined) {
      params = params.set('has_defects', filters.has_defects ? '1' : '0');
    }

    for (const name of ['category', 'language', 'binding_type', 'exclude_defects'] as const) {
      for (const code of filters[name] ?? []) params = params.append(`${name}[]`, code);
    }

    return params;
  }

  getCategories(): Observable<{ data: Category[] }> {
    return this.http.get<{ data: Category[] }>(`${this.api}/categories`);
  }

  getLanguages(): Observable<{ data: Language[] }> {
    return this.http.get<{ data: Language[] }>(`${this.api}/languages`);
  }

  getBook(id: number | string): Observable<BookDetail> {
    return this.http
      .get<ApiData<BookDetail>>(`${environment.apiUrl}/books/${id}`)
      .pipe(map((res) => res.data));
  }
}
