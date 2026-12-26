import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { AdminService } from '../../../../core/admin.service';
import { AvisoService } from '../../../../core/aviso.service';
import { AdminReport, Paginated, ReportReason, ReportStatus } from '../../../../core/models';
import { AdminAvatar } from '../../shared/admin-avatar/admin-avatar';
import { AdminBuscador } from '../../shared/admin-buscador/admin-buscador';
import { AdminFiltro, OpcionFiltro } from '../../shared/admin-filtro/admin-filtro';
import { AdminHeader } from '../../shared/admin-header/admin-header';
import { AdminPaginacion } from '../../shared/admin-paginacion/admin-paginacion';
import { ModalMotivo } from '../../shared/modal-motivo/modal-motivo';
import { NOMBRES_ESTADO_DENUNCIA, nombreMotivo } from '../../shared/utils/denuncias-formato';
import { AccionDenuncia, DenunciaDetalle } from '../denuncia-detalle/denuncia-detalle';

type FiltroEstado = ReportStatus | 'all';

@Component({
  selector: 'app-admin-denuncias',
  imports: [
    DatePipe,
    AdminAvatar,
    AdminBuscador,
    AdminFiltro,
    AdminHeader,
    AdminPaginacion,
    ModalMotivo,
    DenunciaDetalle,
  ],
  templateUrl: './admin-denuncias.html',
  styleUrls: [
    '../../shared/styles/admin-pagina.css',
    '../../shared/styles/admin-badges.css',
    './admin-denuncias.css',
  ],
})
export class AdminDenuncias {
  private readonly admin = inject(AdminService);
  private readonly avisos = inject(AvisoService);

  protected readonly busqueda = signal('');
  protected readonly estado = signal<FiltroEstado>('open');
  protected readonly motivo = signal('');
  protected readonly pagina = signal(1);

  protected readonly motivos = signal<ReportReason[]>([]);
  protected readonly denuncias = signal<AdminReport[]>([]);
  protected readonly meta = signal<Paginated<AdminReport>['meta'] | null>(null);
  protected readonly cargando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly seleccionada = signal<AdminReport | null>(null);

  protected readonly accion = signal<AccionDenuncia | null>(null);
  protected readonly enviando = signal(false);
  protected readonly errorAccion = signal<string | null>(null);

  protected readonly nombresEstado = NOMBRES_ESTADO_DENUNCIA;
  protected readonly opcionesEstado: OpcionFiltro[] = [
    ...Object.entries(NOMBRES_ESTADO_DENUNCIA).map(([valor, texto]) => ({ valor, texto })),
    { valor: 'all', texto: 'Todas' },
  ];
  protected readonly opcionesMotivo = computed<OpcionFiltro[]>(() =>
    this.motivos().map((m) => ({ valor: m.code, texto: m.name })),
  );
  protected readonly filasFalsas = [1, 2, 3, 4, 5, 6];
  protected readonly maxStrikes = 3;

  constructor() {
    this.admin.getReportReasons().subscribe((lista) => this.motivos.set(lista));
    this.cargar();
  }

  protected cargar(): void {
    this.cargando.set(true);
    this.error.set(null);

    this.admin
      .getReports({
        page: this.pagina(),
        status: this.estado(),
        reason: this.motivo(),
        q: this.busqueda(),
      })
      .subscribe({
        next: (respuesta) => {
          this.denuncias.set(respuesta.data);
          this.meta.set(respuesta.meta);
          this.cargando.set(false);
        },
        error: () => {
          this.error.set('No se han podido cargar las denuncias.');
          this.cargando.set(false);
        },
      });
  }

  protected buscar(texto: string): void {
    this.busqueda.set(texto.trim());
    this.volverAEmpezar();
  }

  protected cambiarEstado(valor: string): void {
    this.estado.set(valor as FiltroEstado);
    this.volverAEmpezar();
  }

  protected filtrarMotivo(valor: string): void {
    this.motivo.set(valor);
    this.volverAEmpezar();
  }

  protected irAPagina(numero: number): void {
    this.pagina.set(numero);
    this.cargar();
  }

  protected seleccionar(denuncia: AdminReport): void {
    this.seleccionada.set(denuncia);
  }

  protected nombreDeMotivo(codigo: string): string {
    return nombreMotivo(this.motivos(), codigo);
  }

  protected confirmarAccion(razon: string): void {
    const denuncia = this.seleccionada();
    const accion = this.accion();
    if (!denuncia || !accion) {
      return;
    }

    this.enviando.set(true);
    this.errorAccion.set(null);

    const peticion =
      accion === 'validar'
        ? this.admin.validateReport(denuncia.id, razon)
        : this.admin.dismissReport(denuncia.id, razon);

    peticion.subscribe({
      next: (resuelta) => {
        this.enviando.set(false);
        this.accion.set(null);
        this.avisos.exito(this.mensajeResultado(accion, resuelta));
        this.seleccionada.set(resuelta);
        this.cargar();
      },
      error: (err: HttpErrorResponse) => {
        this.enviando.set(false);
        this.errorAccion.set(err.error?.message ?? 'No se ha podido resolver la denuncia.');
      },
    });
  }

  protected cancelarAccion(): void {
    this.accion.set(null);
    this.errorAccion.set(null);
  }

  private volverAEmpezar(): void {
    this.pagina.set(1);
    this.seleccionada.set(null);
    this.cargar();
  }

  private mensajeResultado(accion: AccionDenuncia, d: AdminReport): string {
    const nombre = d.reported_user.username;
    if (accion === 'descartar') {
      return `Denuncia descartada. ${nombre} no suma ningún strike.`;
    }
    if (d.reported_user.status === 'suspended') {
      return `Denuncia válida. ${nombre} ha llegado a ${this.maxStrikes} strikes y su cuenta se ha suspendido.`;
    }
    if (d.resolution?.strike_added) {
      return `Denuncia válida. ${nombre} suma un strike: lleva ${d.reported_user.strikes} de ${this.maxStrikes}.`;
    }
    return `Denuncia válida, pero sin strike: ${d.reporter.username} ya le había sumado uno a ${nombre}.`;
  }
}
