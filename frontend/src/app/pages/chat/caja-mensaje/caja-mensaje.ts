import { Component, ElementRef, computed, input, output, signal, viewChild } from '@angular/core';

@Component({
  selector: 'app-caja-mensaje',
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
    area.style.height = `${Math.min(area.scrollHeight + 2, 120)}px`;
  }
}
