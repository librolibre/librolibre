import { DatePipe } from '@angular/common';
import { Component, effect, inject, input, output, signal } from '@angular/core';
import { AdminService } from '../../../../core/admin.service';
import { AdminUser, AdminUserDetail, ReportReason } from '../../../../core/models';
import { AdminAvatar } from '../../shared/admin-avatar/admin-avatar';
import { estrellas, formatearValoracion } from '../../shared/utils/admin-formato';
import { NOMBRES_ESTADO_DENUNCIA, nombreMotivo } from '../../shared/utils/denuncias-formato';

@Component({
  imports: [DatePipe, AdminAvatar],
  selector: 'app-usuario-detalle',
  styleUrls: [
    '../../shared/styles/admin-panel.css',
    '../../shared/styles/admin-badges.css',
    './usuario-detalle.css',
  ],
  templateUrl: './usuario-detalle.html',
})
export class UsuarioDetalle {
  private readonly admin = inject(AdminService);

  readonly usuario = input.required<AdminUser>();
  readonly cerrar = output<void>();
  readonly accion = output<'suspender' | 'reactivar'>();

  protected readonly detalle = signal<AdminUserDetail | null>(null);
  protected readonly cargando = signal(false);
  protected readonly error = signal(false);
  private readonly portadasRotas = signal(new Set<string>());
  private readonly motivos = signal<ReportReason[]>([]);

  protected readonly valoracion = formatearValoracion;
  protected readonly estrellas = estrellas;
  protected readonly nombresEstadoDenuncia = NOMBRES_ESTADO_DENUNCIA;
  protected readonly maxStrikes = 3;

  constructor() {
    this.admin.getReportReasons().subscribe((lista) => this.motivos.set(lista));

    effect((onCleanup) => {
      const id = this.usuario().id;
      this.detalle.set(null);
      this.error.set(false);
      this.cargando.set(true);

      const peticion = this.admin.getUser(id).subscribe({
        next: (detalle) => {
          this.detalle.set(detalle);
          this.cargando.set(false);
        },
        error: () => {
          this.error.set(true);
          this.cargando.set(false);
        },
      });

      onCleanup(() => peticion.unsubscribe());
    });
  }

  protected nombreDeMotivo(codigo: string): string {
    return nombreMotivo(this.motivos(), codigo);
  }

  protected portadaVisible(url: string | null): boolean {
    return !!url && !this.portadasRotas().has(url);
  }

  protected marcarPortadaRota(url: string | null): void {
    if (url) {
      this.portadasRotas.update((rotas) => new Set(rotas).add(url));
    }
  }

  protected estadoLibro(estado: string): string {
    const nombres: Record<string, string> = {
      available: 'Disponible',
      reserved: 'Reservado',
      paused: 'Pausado',
      hidden: 'Oculto',
      delivered: 'Entregado',
      withdrawn: 'Retirado',
    };
    return nombres[estado] ?? estado;
  }
}
