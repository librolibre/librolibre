import { DatePipe } from '@angular/common';
import { Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { PerfilNav } from '../../components/perfil-nav/perfil-nav';
import { AvisoService } from '../../core/aviso.service';
import { LibrosService } from '../../core/libros.service';
import { AdminBook, OfferItem, OfferStatus } from '../../core/models';
import { OfertasService } from '../../core/ofertas.service';

const ETIQUETA_ESTADO: Record<OfferStatus, string> = {
  pending: 'Pendiente',
  // Faltaba: una solicitud con contraoferta también llega a esta lista - Laurence
  counteroffer: 'Contraoferta',
  accepted: 'Aceptada',
  rejected: 'Rechazada',
  cancelled: 'Cancelada',
  completed: 'Completada',
};

@Component({
  selector: 'app-ofertas',
  imports: [DatePipe, RouterLink, HeaderComponent, Footer, PerfilNav],
  templateUrl: './ofertas-component.html',
  styleUrl: './ofertas-component.css',
})
export class OfertasComponent implements OnInit {
  private readonly ofertasService = inject(OfertasService);
  private readonly librosService = inject(LibrosService);
  private readonly avisos = inject(AvisoService);

  protected readonly misLibros = signal<AdminBook[]>([]);
  protected readonly libroSeleccionado = signal<AdminBook | null>(null);
  protected readonly ofertasDelLibro = signal<OfferItem[]>([]);

  protected readonly cargando = signal(true);
  protected readonly cargandoDetalle = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly ocupado = signal<number | null>(null);

  protected readonly nombresEstado = ETIQUETA_ESTADO;
  protected readonly filasFalsas = [1, 2, 3];

  ngOnInit(): void {
    this.cargarLibros();
  }

  protected cargarLibros(): void {
    this.cargando.set(true);
    this.error.set(null);

    this.librosService.misLibros(1, '', 100).subscribe({
      next: (res) => {
        this.misLibros.set(res.data);
        this.cargando.set(false);
      },
      error: () => {
        this.error.set('No se han podido cargar tus libros.');
        this.cargando.set(false);
      },
    });
  }

  protected abrirLibro(libro: AdminBook, conEsqueleto = true): void {
    this.libroSeleccionado.set(libro);
    if (conEsqueleto) this.cargandoDetalle.set(true);
    this.error.set(null);

    this.ofertasService.getOfertasPorLibro(libro.id).subscribe({
      next: (res) => {
        console.log('Ofertas recibidas:', res.data);
        this.ofertasDelLibro.set(res.data);
        this.cargandoDetalle.set(false);
      },
      error: () => {
        this.error.set('No se han podido cargar las ofertas de este libro.');
        this.cargandoDetalle.set(false);
      },
    });
  }

  protected volverALibros(): void {
    this.libroSeleccionado.set(null);
    this.ofertasDelLibro.set([]);
    this.error.set(null);
  }

  protected imagenLibro(libro: AdminBook): string | null {
    return libro.cover_url ?? libro.photos?.[0]?.url ?? null;
  }

  private refrescarDetalle(): void {
    const libro = this.libroSeleccionado();
    if (libro) {
      this.abrirLibro(libro, false);
    }
  }

  protected aceptar(oferta: OfferItem): void {
    if (this.ocupado()) return;
    this.ocupado.set(oferta.id);

    this.ofertasService.aceptar(oferta.id).subscribe({
      next: () => {
        this.ocupado.set(null);
        this.avisos.exito('Oferta aceptada.');
        this.refrescarDetalle();
      },
      error: (err) => {
        this.ocupado.set(null);
        this.avisos.error(err?.error?.message ?? 'No se pudo aceptar la oferta.');
      },
    });
  }

  protected rechazar(oferta: OfferItem): void {
    if (this.ocupado()) return;
    this.ocupado.set(oferta.id);

    this.ofertasService.rechazar(oferta.id).subscribe({
      next: () => {
        this.ocupado.set(null);
        this.avisos.exito('Oferta rechazada.');
        this.refrescarDetalle();
      },
      error: (err) => {
        this.ocupado.set(null);
        this.avisos.error(err?.error?.message ?? 'No se pudo rechazar la oferta.');
      },
    });
  }

  protected cancelar(oferta: OfferItem): void {
    if (this.ocupado()) return;
    this.ocupado.set(oferta.id);

    this.ofertasService.cancelar(oferta.id).subscribe({
      next: () => {
        this.ocupado.set(null);
        this.avisos.exito('Oferta cancelada.');
        this.refrescarDetalle();
      },
      error: (err) => {
        this.ocupado.set(null);
        this.avisos.error(err?.error?.message ?? 'No se pudo cancelar la oferta.');
      },
    });
  }
}
