import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from '../../environments/environment';
import { ApiData, ReportReason } from './models';

@Injectable({ providedIn: 'root' })
export class DenunciasService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl;

  motivos(): Observable<ReportReason[]> {
    return this.http
      .get<ApiData<ReportReason[]>>(`${this.api}/report-reasons`)
      .pipe(map((respuesta) => respuesta.data));
  }
  denunciar(denuncia: {
    reported_user_id: number;
    reason: string;
    description: string | null;
    offer_id: number | null;
  }): Observable<unknown> {
    return this.http.post(`${this.api}/reports`, denuncia);
  }
}