import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, input, output, signal, viewChild } from '@angular/core';
import { Router } from '@angular/router';
import { Subscription, forkJoin, interval } from 'rxjs';
import { AuthService } from '../../../core/auth.service';
import { ChatService } from '../../../core/chat.service';
import { Message, Offer } from '../../../core/models';
import { CabeceraChat } from '../cabecera-chat/cabecera-chat';
import { CajaMensaje } from '../caja-mensaje/caja-mensaje';
import { HiloMensajes } from '../hilo-mensajes/hilo-mensajes';
import { ModalDenuncia } from '../../../components/modal-denuncia/modal-denuncia';
import { ModalValoracion } from '../../../components/modal-valoracion/modal-valoracion';

const POLLING_MS = 10_000;

@Component({
  selector: 'app-conversacion',
  imports: [CabeceraChat, HiloMensajes, CajaMensaje, ModalDenuncia, ModalValoracion],
  templateUrl: './conversacion.html',
  styleUrl: './conversacion.css',
})
export class Conversacion {
  readonly offerId = input.required<number>();

  readonly leida = output<number>();
  /** La solicitud ha cambiado de estado (aceptada, entregada…). */
  readonly cambiada = output<void>();

  private readonly chat = inject(ChatService);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly caja = viewChild(CajaMensaje);

  protected readonly solicitud = signal<Offer | null>(null);
  protected readonly mensajes = signal<Message[]>([]);
  protected readonly cursorAnteriores = signal<string | null>(null);
  protected readonly cargandoAnteriores = signal(false);
  protected readonly noLeidosAlAbrir = signal(0);
  protected readonly errorCarga = signal(false);
  protected readonly enviando = signal(false);
  protected readonly errorEnvio = signal<string | null>(null);

  protected readonly miId = computed(() => this.auth.user()?.id ?? null);
  protected readonly denunciando = signal(false);
  protected readonly valorando = signal(false);
  protected readonly otraPersona = computed(() => {
    const s = this.solicitud();
    if (!s) {
      return null;
    }
    return s.requester.id === this.miId() ? s.owner : s.requester;
  });

  constructor() {
    effect((onCleanup) => {
      const id = this.offerId();
      const suscripciones = new Subscription();
      this.reiniciar();

      suscripciones.add(
        forkJoin({ solicitud: this.chat.offer(id), pagina: this.chat.messages(id) }).subscribe({
          next: ({ solicitud, pagina }) => {
            this.solicitud.set(solicitud);
            this.noLeidosAlAbrir.set(solicitud.unread_messages ?? 0);
            this.anadir(pagina.data);
            this.cursorAnteriores.set(pagina.meta.next_cursor);
            this.marcarLeida(id);
          },
          error: () => this.errorCarga.set(true),
        }),
      );

      suscripciones.add(
        this.chat.listen(id).subscribe({
          next: (mensaje) => {
            this.recibir(id, [mensaje]);
            if (mensaje.sender?.id !== this.miId()) {
              this.marcarLeida(id);
            }
          },
          error: () => undefined,
        }),
      );

      suscripciones.add(
        interval(POLLING_MS).subscribe(() => {
          if (this.chat.status() !== 'connected') {
            this.refrescar(id);
          }
        }),
      );

      onCleanup(() => suscripciones.unsubscribe());
    });
  }

  protected cargarAnteriores(): void {
    if (this.cargandoAnteriores()) {
      return;
    }
    this.cargandoAnteriores.set(true);
    this.chat.messages(this.offerId(), this.cursorAnteriores()).subscribe({
      next: (pagina) => {
        this.anadir(pagina.data);
        this.cursorAnteriores.set(pagina.meta.next_cursor);
        this.cargandoAnteriores.set(false);
      },
      error: () => this.cargandoAnteriores.set(false),
    });
  }

  protected enviarMensaje(texto: string): void {
    this.enviando.set(true);
    this.errorEnvio.set(null);

    this.chat.send(this.offerId(), texto).subscribe({
      next: (mensaje) => {
        this.anadir([mensaje]);
        this.enviando.set(false);
        this.noLeidosAlAbrir.set(0); 
        this.caja()?.limpiar();
      },
      error: (respuesta: HttpErrorResponse) => {
        this.enviando.set(false);
        this.errorEnvio.set(this.textoError(respuesta));
      },
    });
  }

  protected alActualizarSolicitud(actualizada: Offer): void {
    this.solicitud.set(actualizada);
    this.valorando.set(actualizada.status === 'completed' && !!actualizada.can_rate);
    this.refrescar(actualizada.id);
  }

  protected alValorar(id: number): void {
    this.valorando.set(false);
    this.refrescar(id);
  }

  /** Abre la solicitud en la página de ofertas, en la pestaña donde está. */
  protected abrirSolicitud(s: Offer): void {
    if (!['pending', 'counteroffer', 'accepted'].includes(s.status)) {
      this.router.navigate(['/perfil/ofertas'], { queryParams: { tab: 'historial' } });
      return;
    }

    const soySolicitante = s.requester.id === this.miId();
    const miLibro = soySolicitante ? s.offered_book : s.requested_book;
    const tab = soySolicitante ? 'enviadas' : 'recibidas';
    this.router.navigate(['/perfil/ofertas'], { queryParams: { book_id: miLibro?.id, tab } });
  }

  private reiniciar(): void {
    this.solicitud.set(null);
    this.valorando.set(false);
    this.mensajes.set([]);
    this.cursorAnteriores.set(null);
    this.noLeidosAlAbrir.set(0);
    this.errorCarga.set(false);
    this.errorEnvio.set(null);
  }
  private refrescar(id: number): void {
    this.chat.messages(id).subscribe((pagina) => {
      const antes = this.mensajes().length;
      this.recibir(id, pagina.data);
      if (this.mensajes().length > antes) {
        this.marcarLeida(id);
      }
    });
  }

  /** Añade los mensajes nuevos; si alguno es un cambio de estado, vuelve a pedir la solicitud. */
  private recibir(id: number, nuevos: Message[]): void {
    const conocidos = new Set(this.mensajes().map((m) => m.id));
    const cambio = nuevos.some((m) => m.type !== 'text' && !conocidos.has(m.id));
    this.anadir(nuevos);
    if (!cambio) return;

    this.cambiada.emit();
    this.chat.offer(id).subscribe((solicitud) => {
      if (this.offerId() === id) this.solicitud.set(solicitud);
    });
  }

  private anadir(nuevos: Message[]): void {
    this.mensajes.update((actuales) => {
      const conocidos = new Set(actuales.map((m) => m.id));
      const frescos = nuevos.filter((m) => !conocidos.has(m.id));
      return [...actuales, ...frescos].sort((a, b) => a.id - b.id);
    });
  }

  private marcarLeida(id: number): void {
    this.chat.markRead(id).subscribe({ next: () => this.leida.emit(id), error: () => undefined });
  }
  private textoError(respuesta: HttpErrorResponse): string {
    const cuerpo = respuesta.error as { message?: string; errors?: Record<string, string[]> } | null;
    return cuerpo?.errors?.['body']?.[0] ?? cuerpo?.message ?? 'No se ha podido enviar el mensaje.';
  }
}
