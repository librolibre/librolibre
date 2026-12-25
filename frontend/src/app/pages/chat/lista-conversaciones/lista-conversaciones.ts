import { Component, computed, inject, input, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { forkJoin, interval } from 'rxjs';
import { AuthService } from '../../../core/auth.service';
import { ChatService } from '../../../core/chat.service';
import { Offer, UserSummary } from '../../../core/models';
import { NOMBRES_ESTADO_SOLICITUD } from '../utils/estados-solicitud';
import { horaLista } from '../utils/fechas-chat';

const REFRESCO_MS = 30_000;

@Component({
  selector: 'app-lista-conversaciones',
  imports: [RouterLink],
  templateUrl: './lista-conversaciones.html',
  styleUrl: './lista-conversaciones.css',
})
export class ListaConversaciones {
  readonly activaId = input<number | null>(null);

  private readonly chat = inject(ChatService);
  private readonly auth = inject(AuthService);

  protected readonly solicitudes = signal<Offer[]>([]);
  protected readonly cargando = signal(true);
  protected readonly error = signal(false);

  protected readonly miId = computed(() => this.auth.user()?.id ?? null);
  protected readonly nombresEstado = NOMBRES_ESTADO_SOLICITUD;
  protected readonly filasFalsas = [1, 2, 3, 4];

  constructor() {
    this.cargar();
    interval(REFRESCO_MS)
      .pipe(takeUntilDestroyed())
      .subscribe(() => this.cargar());
  }

  marcarLeida(id: number): void {
    this.solicitudes.update((lista) =>
      lista.map((s) => (s.id === id ? { ...s, unread_messages: 0 } : s)),
    );
  }

  protected otraPersona(s: Offer): UserSummary {
    return s.requester.id === this.miId() ? s.owner : s.requester;
  }

  protected iniciales(nombre: string): string {
    return nombre
      .split(/\s+/)
      .slice(0, 2)
      .map((parte) => parte.charAt(0).toUpperCase())
      .join('');
  }

  protected hora(s: Offer): string {
    return horaLista(s.updated_at ?? s.created_at);
  }

  private cargar(): void {
    forkJoin({
      enviadas: this.chat.conversaciones('sent'),
      recibidas: this.chat.conversaciones('received'),
      historial: this.chat.conversaciones('history'),
    }).subscribe({
      next: ({ enviadas, recibidas, historial }) => {
        const todas = [...enviadas.data, ...recibidas.data, ...historial.data];
        const unicas = [...new Map(todas.map((s) => [s.id, s])).values()];
        unicas.sort((a, b) => this.fecha(b) - this.fecha(a));
        this.solicitudes.set(unicas);
        this.cargando.set(false);
        this.error.set(false);
      },
      error: () => {
        this.cargando.set(false);
        this.error.set(true);
      },
    });
  }

  private fecha(s: Offer): number {
    return new Date(s.updated_at ?? s.created_at).getTime();
  }
}
