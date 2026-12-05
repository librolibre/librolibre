import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { CatalogBook, CatalogFilters, Category, Language, Paginated } from './models';

@Injectable({ providedIn: 'root' })
export class CatalogService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  getBooks(filters: CatalogFilters = {}): Observable<Paginated<CatalogBook>> {
    let params = new HttpParams();

    if (filters.page) params = params.set('page', filters.page);
    if (filters.per_page) params = params.set('per_page', filters.per_page);
    if (filters.q) params = params.set('q', filters.q);
    if (filters.category) params = params.set('category', filters.category);
    if (filters.language) params = params.set('language', filters.language);
    if (filters.binding_type) params = params.set('binding_type', filters.binding_type);
    if (filters.defects) params = params.set('defects', filters.defects);
    if (filters.condition?.length) {
      filters.condition.forEach((c) => (params = params.append('condition[]', c)));
    }

    return this.http.get<Paginated<CatalogBook>>(`${this.api}/catalog`, { params });
  }

  getCategories(): Observable<{ data: Category[] }> {
    return this.http.get<{ data: Category[] }>(`${this.api}/categories`);
  }

  getLanguages(): Observable<{ data: Language[] }> {
    return this.http.get<{ data: Language[] }>(`${this.api}/languages`);
  }
}
