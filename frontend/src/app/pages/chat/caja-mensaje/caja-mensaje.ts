import { Component, ElementRef, computed, input, output, signal, viewChild } from '@angular/core';
import { SelectorEmoji } from '../selector-emoji/selector-emoji';

const MAXIMO = 1000;

@Component({
  selector: 'app-caja-mensaje',
  imports: [SelectorEmoji],
  templateUrl: './caja-mensaje.html',
  styleUrl: './caja-mensaje.css',
})
export class CajaMensaje {
  readonly soloLectura = input(false);
  readonly enviando = input(false);
  readonly error = input<string | null>(null);

  readonly enviar = output<string>();

  private readonly campo = viewChild<ElementRef<HTMLTextAreaElement>>('campo');

  protected readonly texto = signal('');
  protected readonly puedeEnviar = computed(
    () => !this.enviando() && this.texto().trim().length > 0,
  );

  protected alEscribir(evento: Event): void {
    const area = evento.target as HTMLTextAreaElement;
    this.texto.set(area.value);
    this.ajustarAltura(area);
  }

  protected alPulsarTecla(evento: KeyboardEvent): void {
    if (evento.key === 'Enter' && !evento.shiftKey) {
      evento.preventDefault();
      this.mandar();
    }
  }

  protected insertarEmoji(emoji: string): void {
    const area = this.campo()?.nativeElement;
    if (!area) {
      return;
    }
    const inicio = area.selectionStart ?? area.value.length;
    const fin = area.selectionEnd ?? area.value.length;
    const nuevo = area.value.slice(0, inicio) + emoji + area.value.slice(fin);
    if (nuevo.length > MAXIMO) {
      return;
    }

    area.value = nuevo;
    this.texto.set(nuevo);
    this.ajustarAltura(area);

    const cursor = inicio + emoji.length;
    area.focus();
    area.setSelectionRange(cursor, cursor);
  }

  protected mandar(): void {
    if (!this.puedeEnviar()) {
      return;
    }
    this.enviar.emit(this.texto().trim());
  }

  limpiar(): void {
    this.texto.set('');
    const area = this.campo()?.nativeElement;
    if (area) {
      area.value = '';
      this.ajustarAltura(area);
      area.focus();
    }
  }

    private ajustarAltura(area: HTMLTextAreaElement): void {
    area.style.height = 'auto';
    const alto = area.scrollHeight + 2;
    area.style.height = `${Math.min(alto, 120)}px`;
    area.style.overflowY = alto > 120 ? 'auto' : 'hidden';
  }
}