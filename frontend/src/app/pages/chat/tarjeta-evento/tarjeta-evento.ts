import { Component, computed, input } from '@angular/core';
import { Message } from '../../../core/models';
import { hora } from '../utils/fechas-chat';
import { textoEvento } from '../utils/textos-evento';

@Component({
  selector: 'app-tarjeta-evento',
  templateUrl: './tarjeta-evento.html',
  styleUrl: './tarjeta-evento.css',
})
export class TarjetaEvento {
  readonly mensaje = input.required<Message>();

  protected readonly texto = computed(() => textoEvento(this.mensaje()));
  protected readonly aceptada = computed(() => this.mensaje().type === 'accepted');
  protected readonly hora = computed(() => hora(this.mensaje().created_at));
}
