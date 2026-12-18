import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute } from '@angular/router';
import { interval } from 'rxjs';
import { AuthService } from '../../core/auth.service';
import { ChatService } from '../../core/chat.service';
import { Message, Offer } from '../../core/models';

/** Every few seconds, while there is no real-time connection, the screen asks for new messages (plan B). */
const POLLING_MS = 10_000;

/**
 * BASIC chat screen (#70): it works, but has no design on purpose. The front end team takes it from here
 * (styles, putting it inside the offer detail #58, the unread badge, the report button...).
 *
 * What it does:
 * - Loads the offer (to know if the chat is read-only) and the newest page of messages.
 * - Shows them oldest at the top; «Ver anteriores» loads older pages with the cursor.
 * - Listens for new messages in real time (ChatService.listen). Without a connection, asks every 10 s.
 * - Marks the chat as read when it opens and when a message from the other person arrives.
 *
 * URL: /solicitudes/:id/chat (the offer id).
 */
@Component({
  selector: 'app-chat',
  imports: [DatePipe],
  templateUrl: './chat.html',
})
export class Chat implements OnInit {
  private readonly chat = inject(ChatService);
  private readonly auth = inject(AuthService);
  private readonly route = inject(ActivatedRoute);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly offerId = Number(this.route.snapshot.paramMap.get('id'));

  protected readonly offer = signal<Offer | null>(null);
  /** Oldest first, as they are read. */
  protected readonly messages = signal<Message[]>([]);
  /** To load the older messages; null when there are no more. */
  protected readonly olderCursor = signal<string | null>(null);
  protected readonly text = signal('');
  protected readonly sending = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly loadFailed = signal(false);

  protected readonly status = this.chat.status;
  protected readonly myId = computed(() => this.auth.user()?.id ?? null);
  protected readonly canSend = computed(() => !this.sending() && this.text().trim().length > 0);

  ngOnInit(): void {
    this.chat.offer(this.offerId).subscribe({
      next: (offer) => this.offer.set(offer),
      error: () => this.loadFailed.set(true),
    });

    this.chat.messages(this.offerId).subscribe({
      next: (page) => {
        this.add(page.data);
        this.olderCursor.set(page.meta.next_cursor);
        this.markRead();
      },
      error: () => this.loadFailed.set(true),
    });

    // Real time. If it fails (no Reverb, no connection), the polling below takes over
    this.chat
      .listen(this.offerId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (message) => {
          this.add([message]);
          if (message.sender?.id !== this.myId()) {
            this.markRead();
          }
        },
        error: () => undefined,
      });

    interval(POLLING_MS)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe(() => {
        if (this.status() !== 'connected') {
          this.refresh();
        }
      });
  }

  protected loadOlder(): void {
    this.chat.messages(this.offerId, this.olderCursor()).subscribe((page) => {
      this.add(page.data);
      this.olderCursor.set(page.meta.next_cursor);
    });
  }

  protected send(event: Event): void {
    event.preventDefault();
    if (!this.canSend()) {
      return;
    }

    this.sending.set(true);
    this.error.set(null);

    this.chat.send(this.offerId, this.text().trim()).subscribe({
      next: (message) => {
        // It will also arrive through Echo: add() skips the ids it already has
        this.add([message]);
        this.text.set('');
        this.sending.set(false);
      },
      error: (response: HttpErrorResponse) => {
        this.error.set(this.errorText(response));
        this.sending.set(false);
      },
    });
  }

  protected onInput(event: Event): void {
    this.text.set((event.target as HTMLTextAreaElement).value);
  }

  protected isMine(message: Message): boolean {
    return message.sender !== null && message.sender.id === this.myId();
  }

  /** The cards: offer events, shown as a line of text. */
  protected cardText(message: Message): string {
    const reason = message.payload?.['reason'];

    switch (message.type) {
      case 'offer_created':
        return 'Solicitud enviada';
      case 'counteroffer':
        return 'Contraoferta: se propone otro libro';
      case 'accepted':
        return 'Solicitud aceptada';
      case 'rejected':
        return reason === 'book_reserved' ? 'Solicitud cerrada: el libro se ha reservado en otro intercambio' : 'Solicitud rechazada';
      case 'cancelled':
        if (reason === 'expired') return 'Solicitud caducada: pasaron 3 días sin respuesta';
        if (reason === 'book_reserved') return 'Solicitud cancelada: el libro ofrecido se ha reservado en otro intercambio';
        return 'Solicitud cancelada';
      case 'delivery_confirmed':
        return 'Entrega confirmada';
      case 'completed':
        return 'Intercambio completado';
      case 'rated':
        return 'Valoración enviada';
      default:
        return message.type;
    }
  }

  protected statusText(): string {
    const texts: Record<string, string> = {
      connected: 'conectado',
      connecting: 'conectando…',
      reconnecting: 'reconectando…',
      disconnected: 'sin conexión (se actualiza cada 10 s)',
      failed: 'sin conexión (se actualiza cada 10 s)',
      unavailable: 'no disponible (se actualiza cada 10 s)',
    };
    return texts[this.status()] ?? this.status();
  }

  /** The newest page again (polling): add() keeps only the new ones. */
  private refresh(): void {
    this.chat.messages(this.offerId).subscribe((page) => {
      const before = this.messages().length;
      this.add(page.data);
      if (this.messages().length > before) {
        this.markRead();
      }
    });
  }

  /** Adds messages without repeating any (the same one can come from POST, Echo and polling), ordered by id. */
  private add(incoming: Message[]): void {
    this.messages.update((current) => {
      const known = new Set(current.map((message) => message.id));
      const fresh = incoming.filter((message) => !known.has(message.id));
      return [...current, ...fresh].sort((a, b) => a.id - b.id);
    });
  }

  private markRead(): void {
    // Only the two parties can; an admin reading a reported chat gets 403, and that's fine
    this.chat.markRead(this.offerId).subscribe({ error: () => undefined });
  }

  /** The server's own message for 409 (CHAT_READ_ONLY, USER_BLOCKED) and 422. */
  private errorText(response: HttpErrorResponse): string {
    const body = response.error as { message?: string; errors?: Record<string, string[]> } | null;
    return body?.errors?.['body']?.[0] ?? body?.message ?? 'No se ha podido enviar el mensaje.';
  }
}
