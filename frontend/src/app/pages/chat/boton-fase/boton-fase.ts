import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, input, output, signal } from '@angular/core';
import { Router } from '@angular/router';
import { Observable, switchMap } from 'rxjs';
import { AvisoService } from '../../../core/aviso.service';
import { ChatService } from '../../../core/chat.service';
import { Offer } from '../../../core/models';
import { OfertasService } from '../../../core/ofertas.service';

type Fase = 'aceptar' | 'esperando' | 'entregar' | 'entregada' | 'valorar' | 'ninguna';


@Component({
  selector: 'app-boton-fase',
  templateUrl: './boton-fase.html',
  styleUrls: ['../styles/boton-chat.css', './boton-fase.css'],
})
export class BotonFase {
  readonly solicitud = input.required<Offer>();
  readonly miId = input<number | null>(null);

  readonly actualizada = output<Offer>();

  private readonly chat = inject(ChatService);
  private readonly ofertas = inject(OfertasService);
  private readonly avisos = inject(AvisoService);
  private readonly router = inject(Router);

  protected readonly preguntando = signal(false);
  protected readonly enviando = signal(false);

  private readonly soyPropietario = computed(() => this.solicitud().owner.id === this.miId());

  protected readonly otro = computed(() =>
    this.soyPropietario() ? this.solicitud().requester : this.solicitud().owner,
  );

  protected readonly fase = computed<Fase>(() => {
    const s = this.solicitud();
    if (s.status === 'pending') {
      return this.soyPropietario() ? 'aceptar' : 'esperando';
    }
    if (s.status === 'accepted') {
      return s.delivery_confirmed_by_me ? 'entregada' : 'entregar';
    }
    if (s.status === 'completed' && s.can_rate) {
      return 'valorar';
    }
    return 'ninguna';
  });

  protected confirmar(): void {
    if (this.enviando()) {
      return;
    }
    const id = this.solicitud().id;
    const aceptando = this.fase() === 'aceptar';

    const peticion: Observable<Offer> = aceptando
      ? this.ofertas.aceptar(id).pipe(switchMap(() => this.chat.offer(id)))
      : this.chat.confirmarEntrega(id);

    this.enviando.set(true);
    peticion.subscribe({
      next: (actualizada) => {
        this.enviando.set(false);
        this.preguntando.set(false);
        this.avisos.exito(this.mensajeExito(aceptando, actualizada));
        this.actualizada.emit(actualizada);
      },
      error: (err: HttpErrorResponse) => {
        this.enviando.set(false);
        this.avisos.error(err.error?.message ?? 'No se ha podido completar la acción.');
      },
    });
  }

  protected valorar(): void {
    this.router.navigate(['/usuarios', this.otro().id, 'valoraciones'], {
      queryParams: { valorar: this.solicitud().id },
    });
  }

  private mensajeExito(aceptando: boolean, s: Offer): string {
    if (aceptando) {
      return 'Solicitud aceptada. Ya podéis quedar para el intercambio.';
    }
    return s.status === 'completed'
      ? '¡Intercambio completado! 🎉'
      : `Entrega confirmada. Falta que ${this.otro().username} la confirme.`;
  }
}