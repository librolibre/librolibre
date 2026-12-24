import { HttpClient } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, Subscription, interval, tap } from 'rxjs';
import { environment } from '../../environments/environment';
import { AppNotification, Paginated } from './models';

@Injectable({ providedIn: 'root' })
export class NotificacionesService {
  private readonly http = inject(HttpClient);
  private readonly api = `${environment.apiUrl}/notifications`;

  readonly notificaciones = signal<AppNotification[]>([]);
  readonly noLeidas = signal<number>(0);
  readonly cargando = signal<boolean>(false);

  private pollingSub?: Subscription;

  /** Pide solo el número de no leídas */
  cargarContador(): Observable<{ count: number }> {
    return this.http
      .get<{ count: number }>(`${this.api}/unread-count`)
      .pipe(tap((res) => this.noLeidas.set(res.count ?? 0)));
  }

  /** Pide la lista de notificaciones */
  cargarLista(page = 1): Observable<Paginated<AppNotification>> {
    this.cargando.set(true);
    return this.http.get<Paginated<AppNotification>>(`${this.api}?page=${page}`).pipe(
      tap({
        next: (res) => {
          this.notificaciones.set(res.data);
          this.cargando.set(false);
        },
        error: () => this.cargando.set(false),
      }),
    );
  }

  /** Marca una notificación como leída */
  marcarLeida(id: string): Observable<unknown> {
    return this.http.post(`${this.api}/${id}/read`, {}).pipe(
      tap(() => {
        this.notificaciones.update((lista) =>
          lista.map((n) => (n.id === id ? { ...n, read_at: new Date().toISOString() } : n)),
        );
        this.noLeidas.update((c) => Math.max(0, c - 1));
      }),
    );
  }

  /** Marca todas como leídas y pone el contador a 0 */
  marcarTodasLeidas(): Observable<unknown> {
    return this.http.post(`${this.api}/read-all`, {}).pipe(
      tap(() => {
        const ahora = new Date().toISOString();
        this.notificaciones.update((lista) =>
          lista.map((n) => ({ ...n, read_at: n.read_at ?? ahora })),
        );
        this.noLeidas.set(0);
      }),
    );
  }

  /** Arranca el refresco periódico cada 30 s */
  iniciarPolling(cadaMs = 30000): void {
    this.detenerPolling();
    this.cargarContador().subscribe();
    this.pollingSub = interval(cadaMs).subscribe(() => {
      this.cargarContador().subscribe();
    });
  }

  detenerPolling(): void {
    this.pollingSub?.unsubscribe();
    this.pollingSub = undefined;
  }

  /** Opcional: conectar a Echo si ya lo tienes inicializado en tu RealtimeService */
  escucharTiempoReal(echo: any, userId: number): void {
    echo.private(`user.${userId}`).listen('.NotificationReceived', (payload: AppNotification) => {
      this.noLeidas.update((c) => c + 1);
      this.notificaciones.update((lista) => [payload, ...lista]);
    });
  }
}
