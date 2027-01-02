import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { environment } from '../../environments/environment';
import { ApiData, UserSummary } from './models';

@Injectable({ providedIn: 'root' })
export class BloqueosService {
  private readonly http = inject(HttpClient);
  private readonly api = `${environment.apiUrl}/blocks`;

  bloqueados(): Observable<UserSummary[]> {
    return this.http.get<ApiData<UserSummary[]>>(this.api).pipe(map(({ data }) => data));
  }

  bloquear(userId: number): Observable<unknown> {
    return this.http.post(this.api, { user_id: userId });
  }

  desbloquear(userId: number): Observable<unknown> {
    return this.http.delete(`${this.api}/${userId}`);
  }
}
