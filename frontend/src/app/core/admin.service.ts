import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from '../../environments/environment';
import {
  AdminBook,
  AdminBookFilter,
  AdminReport,
  AdminReportFilter,
  AdminUser,
  AdminUserDetail,
  AdminUserFilter,
  ApiData,
  Paginated,
  ReportReason,
} from './models';

@Injectable({ providedIn: 'root' })
export class AdminService {
  private readonly http = inject(HttpClient);
  private readonly api = `${environment.apiUrl}/admin`;

  // ---- Usuarios ----

  getUsers(filter: AdminUserFilter = {}): Observable<Paginated<AdminUser>> {
    let params = new HttpParams();
    if (filter.page) {
      params = params.set('page', filter.page);
    }
    if (filter.q) {
      params = params.set('q', filter.q);
    }
    if (filter.status) {
      params = params.set('status', filter.status);
    }
    return this.http.get<Paginated<AdminUser>>(`${this.api}/users`, { params });
  }

  getUser(id: number): Observable<AdminUserDetail> {
    return this.http
      .get<ApiData<AdminUserDetail>>(`${this.api}/users/${id}`)
      .pipe(map((response) => response.data));
  }

  suspendUser(id: number, reason: string): Observable<unknown> {
    return this.http.post(`${this.api}/users/${id}/suspend`, { reason });
  }

  reactivateUser(id: number, reason: string): Observable<unknown> {
    return this.http.post(`${this.api}/users/${id}/reactivate`, { reason });
  }

  // ---- Libros ----

  getBooks(filter: AdminBookFilter = {}): Observable<Paginated<AdminBook>> {
    let params = new HttpParams();
    if (filter.page) {
      params = params.set('page', filter.page);
    }
    if (filter.q) {
      params = params.set('q', filter.q);
    }
    if (filter.status) {
      params = params.set('status', filter.status);
    }
    return this.http.get<Paginated<AdminBook>>(`${this.api}/books`, { params });
  }

  hideBook(id: number, reason: string, confirmCancellation = false): Observable<AdminBook> {
    return this.http
      .post<ApiData<AdminBook>>(`${this.api}/books/${id}/hide`, {
        reason,
        confirm_cancellation: confirmCancellation,
      })
      .pipe(map((response) => response.data));
  }

  restoreBook(id: number): Observable<AdminBook> {
    return this.http
      .post<ApiData<AdminBook>>(`${this.api}/books/${id}/restore`, {})
      .pipe(map((response) => response.data));
  }

  // ---- Denuncias ----

  /** The API defaults to open reports when no status is sent. */
  getReports(filter: AdminReportFilter = {}): Observable<Paginated<AdminReport>> {
    let params = new HttpParams();
    if (filter.page) {
      params = params.set('page', filter.page);
    }
    if (filter.status) {
      params = params.set('status', filter.status);
    }
    if (filter.reason) {
      params = params.set('reason', filter.reason);
    }
    if (filter.reported_user_id) {
      params = params.set('reported_user_id', filter.reported_user_id);
    }
    if (filter.q) {
      params = params.set('q', filter.q);
    }
    return this.http.get<Paginated<AdminReport>>(`${this.api}/reports`, { params });
  }

  /** The detail adds `reported_user_history`. */
  getReport(id: number): Observable<AdminReport> {
    return this.http
      .get<ApiData<AdminReport>>(`${this.api}/reports/${id}`)
      .pipe(map((response) => response.data));
  }

  validateReport(id: number, reason: string): Observable<AdminReport> {
    return this.http
      .post<ApiData<AdminReport>>(`${this.api}/reports/${id}/validate`, { reason })
      .pipe(map((response) => response.data));
  }

  dismissReport(id: number, reason: string): Observable<AdminReport> {
    return this.http
      .post<ApiData<AdminReport>>(`${this.api}/reports/${id}/dismiss`, { reason })
      .pipe(map((response) => response.data));
  }

  /** Not under /admin: users need it too, to report someone. */
  getReportReasons(): Observable<ReportReason[]> {
    return this.http
      .get<ApiData<ReportReason[]>>(`${environment.apiUrl}/report-reasons`)
      .pipe(map((response) => response.data));
  }
}