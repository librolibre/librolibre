import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, input, output, signal } from '@angular/core';
import { AvisoService } from '../../core/aviso.service';
import { OfferItem } from '../../core/models';
import { PerfilService } from '../../core/perfil.service';

@Component({
  selector: 'app-modal-valoracion',
  templateUrl: './modal-valoracion.html',
  styleUrl: './modal-valoracion.css',
  host: { '(document:keydown.escape)': 'salir()' },
})
export class ModalValoracion {
  readonly nombre = input.required<string>();
  /** Los intercambios que se pueden valorar; si hay varios, se elige uno. */
  readonly ofertas = input.required<OfferItem[]>();

  readonly cerrar = output<void>();
  readonly valorada = output<number>();

  private readonly perfil = inject(PerfilService);
  private readonly avisos = inject(AvisoService);

  protected readonly estrellas = [1, 2, 3, 4, 5];
  protected readonly maximo = 500;

  protected readonly puntuacion = signal(0);
  protected readonly comentario = signal('');
  protected readonly enviando = signal(false);
  protected readonly elegida = signal<number | null>(null);

  protected readonly ofertaId = computed(() =>
    this.ofertas().length === 1 ? this.ofertas()[0].id : this.elegida(),
  );
  protected readonly valida = computed(() => this.ofertaId() !== null && this.puntuacion() > 0);

  protected elegir(evento: Event): void {
    this.elegida.set(Number((evento.target as HTMLSelectElement).value));
  }

  protected alEscribir(evento: Event): void {
    this.comentario.set((evento.target as HTMLTextAreaElement).value);
  }

  protected salir(): void {
    if (!this.enviando()) this.cerrar.emit();
  }

  protected enviar(): void {
    const id = this.ofertaId();
    if (id === null || !this.valida() || this.enviando()) return;

    this.enviando.set(true);
    this.perfil
      .crearValoracion(id, {
        score: this.puntuacion(),
        comment: this.comentario().trim() || null,
      })
      .subscribe({
        next: ({ is_published }) => {
          this.enviando.set(false);
          this.avisos.exito(
            is_published
              ? '¡Gracias! Vuestras valoraciones ya están publicadas.'
              : '¡Gracias! Tu valoración se publicará cuando la otra persona también te valore.',
          );
          this.valorada.emit(id);
        },
        error: (err: HttpErrorResponse) => {
          this.enviando.set(false);
          this.avisos.error(err.error?.message ?? 'No se pudo guardar la valoración.');
        },
      });
  }
}
