import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from '../../environments/environment';
import {
  ApiData,
  BookDetail,
  CatalogBook,
  CatalogFilters,
  Category,
  Language,
  Paginated,
} from './models';

@Injectable({ providedIn: 'root' })
export class CatalogService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  getBooks(filters: CatalogFilters = {}): Observable<Paginated<CatalogBook>> {
    let params = new HttpParams();

    if (filters.page && filters.page > 1) params = params.set('page', filters.page);
    if (filters.q) params = params.set('q', filters.q);
    if (filters.category) params = params.set('category', filters.category);
    if (filters.language) params = params.set('language', filters.language);
    if (filters.min_condition) params = params.set('min_condition', filters.min_condition);
    if (filters.binding_type) params = params.set('binding_type', filters.binding_type);
    if (filters.is_donation) params = params.set('is_donation', '1');
    if (filters.max_distance) params = params.set('max_distance', filters.max_distance);
    if (filters.sort) params = params.set('sort', filters.sort);
    if (filters.has_defects !== undefined) {
      params = params.set('has_defects', filters.has_defects ? '1' : '0');
    }

    if (filters.exclude_defects?.length) {
      filters.exclude_defects.forEach((code) => {
        params = params.append('exclude_defects[]', code);
      });
    }

    return this.http.get<Paginated<CatalogBook>>(`${this.api}/catalog`, { params });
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
