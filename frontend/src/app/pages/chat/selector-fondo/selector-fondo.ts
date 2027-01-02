import { Component, ElementRef, inject, signal } from '@angular/core';
import { FondoChatService } from '../../../core/fondo-chat.service';
import { FONDOS_CHAT, FondoChat, ID_FOTO_PROPIA } from '../utils/fondos-chat';

@Component({
  selector: 'app-selector-fondo',
  templateUrl: './selector-fondo.html',
  styleUrls: ['../styles/boton-chat.css', './selector-fondo.css'],
  host: {
    '(document:click)': 'clickFuera($event)',
    '(document:keydown.escape)': 'abierto.set(false)',
  },
})
export class SelectorFondo {
  protected readonly fondos = inject(FondoChatService);
  private readonly elemento = inject(ElementRef<HTMLElement>);

  protected readonly abierto = signal(false);
  protected readonly subiendo = signal(false);
  protected readonly aviso = signal<string | null>(null);

  protected readonly idFoto = ID_FOTO_PROPIA;
  protected readonly grupos: { titulo: string; fondos: FondoChat[] }[] = [
    { titulo: 'Colores', fondos: FONDOS_CHAT.filter((f) => f.grupo === 'color') },
    { titulo: 'Degradados', fondos: FONDOS_CHAT.filter((f) => f.grupo === 'degradado') },
    { titulo: 'Patrones', fondos: FONDOS_CHAT.filter((f) => f.grupo === 'patron') },
  ];

  protected alternar(): void {
    this.abierto.update((a) => !a);
    this.aviso.set(null);
  }

  protected async elegirFoto(evento: Event): Promise<void> {
    const input = evento.target as HTMLInputElement;
    const archivo = input.files?.[0];
    input.value = ''; 
    if (!archivo) {
      return;
    }
    this.subiendo.set(true);
    this.aviso.set(await this.fondos.ponerFoto(archivo));
    this.subiendo.set(false);
  }

  protected clickFuera(evento: Event): void {
    if (!this.elemento.nativeElement.contains(evento.target as Node)) {
      this.abierto.set(false);
    }
  }
}