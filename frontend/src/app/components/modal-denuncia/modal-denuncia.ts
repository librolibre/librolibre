import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, input, output, signal } from '@angular/core';
import { DenunciasService } from '../../core/denuncias.service';
import { ReportReason, UserSummary } from '../../core/models';

@Component({
  selector: 'app-modal-denuncia',
  templateUrl: './modal-denuncia.html',
  styleUrl: './modal-denuncia.css',
  host: { '(document:keydown.escape)': 'cerrar.emit()' },
})
export class ModalDenuncia {
  readonly usuario = input.required<UserSummary>();
  readonly offerId = input<number | null>(null);

  readonly cerrar = output<void>();

  private readonly denuncias = inject(DenunciasService);

  protected readonly motivos = signal<ReportReason[]>([]);
  protected readonly motivo = signal<string>('');
  protected readonly descripcion = signal('');
  protected readonly enviando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly enviada = signal(false);

  protected readonly maximo = 500;

  private readonly motivoElegido = computed(() => this.motivos().find((m) => m.code === this.motivo()));
  protected readonly pideDescripcion = computed(() => this.motivoElegido()?.requires_description ?? false);
  protected readonly valida = computed(
    () => this.motivo() !== '' && (!this.pideDescripcion() || this.descripcion().trim().length > 0),
  );

  constructor() {
    this.denuncias.motivos().subscribe({
      next: (lista) => this.motivos.set(lista),
      error: () => this.error.set('No se han podido cargar los motivos.'),
    });
  }

  protected alEscribir(evento: Event): void {
    this.descripcion.set((evento.target as HTMLTextAreaElement).value);
  }

  protected enviar(): void {
    if (!this.valida() || this.enviando()) {
      this.error.set(this.pideDescripcion() ? 'Cuéntanos qué ha pasado.' : 'Elige un motivo.');
      return;
    }

    this.enviando.set(true);
    this.error.set(null);

    this.denuncias
      .denunciar({
        reported_user_id: this.usuario().id,
        reason: this.motivo(),
        description: this.descripcion().trim() || null,
        offer_id: this.offerId(),
      })
      .subscribe({
        next: () => {
          this.enviando.set(false);
          this.enviada.set(true);
        },
        error: (err: HttpErrorResponse) => {
          this.enviando.set(false);
          this.error.set(err.error?.message ?? 'No se ha podido enviar la denuncia.');
        },
      });
  }
}
