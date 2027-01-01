import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import Echo, { type ConnectionStatus } from 'laravel-echo';
import Pusher from 'pusher-js';
import { Observable, map, switchMap, throwError } from 'rxjs';
import { environment } from '../../environments/environment';
import { AuthService } from './auth.service';
import { ApiData, CursorPaginated, Message, Offer, Paginated, RealtimeConfig } from './models';

/** The connection to Reverb: Echo's own statuses, plus 'unavailable' when the server has no Reverb at all. */
export type RealtimeStatus = ConnectionStatus | 'unavailable';

/**
 * The chat of an offer (#70). Two ways of getting messages:
 *
 * 1. REST (HttpClient, the interceptor adds the token): the history, sending and marking as read.
 * 2. Real time (Laravel Echo + Reverb): the new messages arrive on their own while the chat is open.
 *
 * How the real time works, step by step (see `listen`):
 * - GET /broadcasting/config gives Reverb's public key and where it is (it changes between local and Laravel Cloud).
 * - Echo opens a WebSocket to Reverb and asks to join the private channel `offer.{id}`.
 * - Because the channel is private, Echo first calls POST /api/broadcasting/auth with our token; Laravel checks
 *   that we are one of the two parties and signs the request, and Reverb lets us in.
 * - From then on, every MessageSent on that channel (a person's message or an offer event card) arrives here.
 *
 * If Reverb isn't there or the connection fails, `status` says so and the screen asks for new messages every few
 * seconds instead (polling). The messages are always saved by the API, so nothing is lost either way.
 */
@Injectable({ providedIn: 'root' })
export class ChatService {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);
  private readonly api = environment.apiUrl;

  /** How the real-time connection is doing, for the screen (and to know when to poll). */
  readonly status = signal<RealtimeStatus>('disconnected');

  /** The offer: who the other party is, the book, and whether the chat is read-only. */
  offer(offerId: number): Observable<Offer> {
    return this.http
      .get<ApiData<Offer>>(`${this.api}/offers/${offerId}`)
      .pipe(map((response) => response.data));
  }

  conversaciones(inbox: 'sent' | 'received' | 'history' | 'chats'): Observable<Paginated<Offer>> {
    const params = new HttpParams().set('inbox', inbox);
    return this.http.get<Paginated<Offer>>(`${this.api}/offers`, { params });
  }

  /** A page of messages, newest first. Without a cursor, the newest page; with `next_cursor`, the older ones. */
  messages(offerId: number, cursor?: string | null): Observable<CursorPaginated<Message>> {
    const params = cursor ? new HttpParams().set('cursor', cursor) : undefined;

    return this.http.get<CursorPaginated<Message>>(`${this.api}/offers/${offerId}/messages`, { params });
  }

  send(offerId: number, body: string): Observable<Message> {
    return this.http
      .post<ApiData<Message>>(`${this.api}/offers/${offerId}/messages`, { body })
      .pipe(map((response) => response.data));
  }

  /** My unread count for this chat goes to 0 (and its notification is read). */
  markRead(offerId: number): Observable<void> {
    return this.http.post<void>(`${this.api}/offers/${offerId}/messages/read`, {});
  }

  /**
   * The new messages of this chat, as they arrive. Unsubscribing leaves the channel and closes the connection,
   * so each open chat screen has its own Echo (simple, and it always uses the current token).
   * Fails at once if the server has no Reverb: the screen then polls.
   */
  listen(offerId: number): Observable<Message> {
    return this.http.get<ApiData<RealtimeConfig | null>>(`${this.api}/broadcasting/config`).pipe(
      switchMap(({ data }) => {
        if (data === null) {
          this.status.set('unavailable');
          return throwError(() => new Error('El servidor no tiene chat en tiempo real.'));
        }
        return this.subscribeTo(offerId, data);
      }),
    );
  }

  private subscribeTo(offerId: number, config: RealtimeConfig): Observable<Message> {
    return new Observable<Message>((subscriber) => {
      const channel = `offer.${offerId}`;

      const echo = new Echo({
        broadcaster: 'reverb',
        Pusher,
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        // Private channels: Echo asks our API first, with the same token as every other call
        authEndpoint: `${this.api}/broadcasting/auth`,
        auth: {
          headers: {
            Authorization: `Bearer ${this.auth.token()}`,
            Accept: 'application/json',
          },
        },
      });

      this.status.set(echo.connectionStatus());
      const stopWatching = echo.connector.onConnectionChange((status) => this.status.set(status));

      echo
        .private(channel)
        // The dot: the event has its own name (broadcastAs), not the class name App\Events\MessageSent
        .listen('.MessageSent', (message: Message) => subscriber.next(message))
        // e.g. 403 from /broadcasting/auth: we are not allowed in this channel
        .error(() => this.status.set('failed'));

      return () => {
        stopWatching();
        echo.leave(channel);
        echo.disconnect();
        this.status.set('disconnected');
      };
    });
  }

  confirmarEntrega(offerId: number): Observable<Offer> {
    return this.http
      .post<ApiData<Offer>>(`${this.api}/offers/${offerId}/confirm-delivery`, {})
      .pipe(map((respuesta) => respuesta.data));
  }
}
