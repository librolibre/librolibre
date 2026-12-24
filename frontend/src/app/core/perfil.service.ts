import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map, tap } from 'rxjs';
import { environment } from '../../environments/environment';
import { AuthService } from './auth.service';
import { ApiData, OwnUser, Paginated, PublicRating, UpdatePerfilDto } from './models';

@Injectable({ providedIn: 'root' })
export class PerfilService {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);
  private readonly api = `${environment.apiUrl}/me`;

  getMe(): Observable<OwnUser> {
    return this.http.get<ApiData<OwnUser>>(this.api).pipe(
      map((res) => res.data),
      tap((user) => this.auth.user.set(user)),
    );
  }

  getUser(userId: number): Observable<OwnUser> {
    return this.http
      .get<ApiData<OwnUser>>(`${environment.apiUrl}/users/${userId}`)
      .pipe(map((res) => res.data));
  }

  updateMe(data: UpdatePerfilDto): Observable<OwnUser> {
    return this.http.patch<ApiData<OwnUser>>(this.api, data).pipe(
      map((res) => res.data),
      tap((user) => this.auth.user.set(user)),
    );
  }

  updatePhoto(file: File): Observable<OwnUser> {
    const formData = new FormData();
    formData.append('photo', file);

    return this.http.post<ApiData<OwnUser>>(`${this.api}/photo`, formData).pipe(
      map((res) => res.data),
      tap((user) => this.auth.user.set(user)),
    );
  }

  deleteMe(): Observable<void> {
    // Quitamos el /me duplicado
    return this.http.delete<void>(this.api);
  }

  getValoraciones(userId: number, page = 1): Observable<Paginated<PublicRating>> {
    // Usamos environment.apiUrl para no meter /me delante de /users
    return this.http.get<Paginated<PublicRating>>(
      `${environment.apiUrl}/users/${userId}/ratings?page=${page}`,
    );
  }

  crearValoracion(
    offerId: number,
    payload: { score: number; comment: string | null },
  ): Observable<unknown> {
    return this.http.post(`${environment.apiUrl}/offers/${offerId}/rating`, payload);
  }

  buscarCoordenadasPorCp(cp: string): Observable<{ latitude: number; longitude: number } | null> {
    const url = `https://nominatim.openstreetmap.org/search?postalcode=${encodeURIComponent(cp.trim())}&country=Spain&format=json&limit=1`;

    return this.http.get<Array<{ lat: string; lon: string }>>(url).pipe(
      map((res) => {
        if (!res?.length) return null;
        return {
          latitude: Number(parseFloat(res[0].lat).toFixed(3)),
          longitude: Number(parseFloat(res[0].lon).toFixed(3)),
        };
      }),
    );
  }
}
