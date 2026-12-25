import { Component, computed, input } from '@angular/core';
import { Message } from '../../../core/models';
import { hora } from '../utils/fechas-chat';


@Component({
  selector: 'app-burbuja-mensaje',
  templateUrl: './burbuja-mensaje.html',
  styleUrl: './burbuja-mensaje.css',
  host: {
    '[class.mia]': 'mia()',
    '[class.con-hora]': 'mostrarHora()',
  },
})
export class BurbujaMensaje {
  readonly mensaje = input.required<Message>();

  readonly mia = input(false);
  readonly mostrarHora = input(true);

  protected readonly hora = computed(() => hora(this.mensaje().created_at));
}
