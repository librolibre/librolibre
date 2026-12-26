import { CUSTOM_ELEMENTS_SCHEMA, Component, ElementRef, inject, output, signal } from '@angular/core';
import 'emoji-picker-element';
import es from 'emoji-picker-element/i18n/es';

@Component({
  selector: 'app-selector-emoji',
  templateUrl: './selector-emoji.html',
  styleUrl: './selector-emoji.css',
  schemas: [CUSTOM_ELEMENTS_SCHEMA],
  host: {
    '(document:click)': 'clickFuera($event)',
    '(document:keydown.escape)': 'abierto.set(false)',
  },
})
export class SelectorEmoji {
  readonly elegir = output<string>();

  private readonly elemento = inject(ElementRef<HTMLElement>);

  protected readonly abierto = signal(false);

  protected readonly textos = es;

  protected alElegir(evento: Event): void {
    const emoji = (evento as CustomEvent<{ unicode?: string }>).detail.unicode;
    if (emoji) {
      this.elegir.emit(emoji);
    }
  }

  protected clickFuera(evento: Event): void {
    if (!this.elemento.nativeElement.contains(evento.target as Node)) {
      this.abierto.set(false);
    }
  }
}
