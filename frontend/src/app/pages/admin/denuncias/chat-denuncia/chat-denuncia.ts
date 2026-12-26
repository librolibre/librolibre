import { Component, inject, input, output, signal } from '@angular/core';
import { ChatService } from '../../../../core/chat.service';
import { Message, UserSummary } from '../../../../core/models';
import { HiloMensajes } from '../../../chat/hilo-mensajes/hilo-mensajes';

@Component({
  selector: 'app-chat-denuncia',
  imports: [HiloMensajes],
  templateUrl: './chat-denuncia.html',
  styleUrl: './chat-denuncia.css',
  host: { '(document:keydown.escape)': 'cerrar.emit()' },
})
export class ChatDenuncia {
  readonly offerId = input.required<number>();
  readonly denunciante = input.required<UserSummary>();
  readonly denunciado = input.required<UserSummary>();

  readonly cerrar = output<void>();

  private readonly chat = inject(ChatService);

  protected readonly mensajes = signal<Message[]>([]);
  protected readonly cursorAnteriores = signal<string | null>(null);
  protected readonly cargando = signal(true);
  protected readonly cargandoAnteriores = signal(false);
  protected readonly error = signal<string | null>(null);

  ngOnInit(): void {
    this.chat.messages(this.offerId()).subscribe({
      next: (pagina) => {
        this.anadir(pagina.data);
        this.cursorAnteriores.set(pagina.meta.next_cursor);
        this.cargando.set(false);
      },
      error: () => {
        this.cargando.set(false);
        this.error.set('No se ha podido cargar la conversación.');
      },
    });
  }

  protected cargarAnteriores(): void {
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

  private anadir(nuevos: Message[]): void {
    this.mensajes.update((actuales) => {
      const conocidos = new Set(actuales.map((m) => m.id));
      return [...actuales, ...nuevos.filter((m) => !conocidos.has(m.id))].sort((a, b) => a.id - b.id);
    });
  }
}