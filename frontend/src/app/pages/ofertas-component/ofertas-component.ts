import { DatePipe } from '@angular/common';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { PerfilNav } from '../../components/perfil-nav/perfil-nav';
import { AvisoService } from '../../core/aviso.service';
import { LibrosService } from '../../core/libros.service';
import { AdminBook, OfferItem, OfferStatus } from '../../core/models';
import { OfertasService } from '../../core/ofertas.service';
import { PerfilService } from '../../core/perfil.service';

const ETIQUETA_ESTADO: Record<OfferStatus, string> = {
  pending: 'Pendiente',
  counteroffer: 'Contraoferta',
  accepted: 'Aceptada',
  rejected: 'Rechazada',
  cancelled: 'Cancelada',
  completed: 'Completada',
};

@Component({
  selector: 'app-ofertas',
  imports: [DatePipe, RouterLink, HeaderComponent, Footer, PerfilNav, FormsModule],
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

  private readonly perfilService = inject(PerfilService);

  protected readonly ofertaAValorar = signal<OfferItem | null>(null);
  protected readonly puntuacion = signal(5);
  protected readonly comentario = signal('');
  protected readonly enviandoValoracion = signal(false);
  protected readonly estrellasArray = [1, 2, 3, 4, 5];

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

  protected abrirModalValoracion(oferta: OfferItem): void {
    this.ofertaAValorar.set(oferta);
    this.puntuacion.set(5);
    this.comentario.set('');
  }

  protected cerrarModalValoracion(): void {
    if (this.enviandoValoracion()) return;
    this.ofertaAValorar.set(null);
  }

  protected enviarValoracion(): void {
    const oferta = this.ofertaAValorar();
    if (!oferta || this.enviandoValoracion()) return;

    this.enviandoValoracion.set(true);

    this.perfilService
      .crearValoracion(oferta.id, {
        score: this.puntuacion(),
        comment: this.comentario().trim() || null,
      })
      .subscribe({
        next: () => {
          this.enviandoValoracion.set(false);
          this.ofertaAValorar.set(null);
          this.avisos.exito('¡Gracias por tu valoración!');
          this.refrescarDetalle();
        },
        error: (err) => {
          this.enviandoValoracion.set(false);
          this.avisos.error(err?.error?.message ?? 'No se pudo guardar la valoración.');
        },
      });
  }
}
