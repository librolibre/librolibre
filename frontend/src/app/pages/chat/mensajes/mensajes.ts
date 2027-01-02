import { Component, computed, inject } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { HeaderComponent } from '../../../components/header/header';
import { Conversacion } from '../conversacion/conversacion';
import { ListaConversaciones } from '../lista-conversaciones/lista-conversaciones';
import { AdminAviso } from '../../admin/shared/admin-aviso/admin-aviso';

@Component({
  selector: 'app-mensajes',
  imports: [HeaderComponent, Conversacion, ListaConversaciones, RouterLink, AdminAviso],
  templateUrl: './mensajes.html',
  styleUrl: './mensajes.css',
})
export class Mensajes {
  private readonly parametros = toSignal(inject(ActivatedRoute).paramMap);

  protected readonly offerId = computed(() => Number(this.parametros()?.get('id')) || null);
}