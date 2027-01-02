import { Component, computed, input, output } from '@angular/core';
import { BookOwner, Offer, OfferBookSummary, UserSummary } from '../../../core/models';
import { NOMBRES_ESTADO_SOLICITUD } from '../utils/estados-solicitud';
import { SelectorFondo } from '../selector-fondo/selector-fondo';
import { BotonFase } from '../boton-fase/boton-fase';

@Component({
  selector: 'app-cabecera-chat',
  imports: [SelectorFondo, BotonFase],
  templateUrl: './cabecera-chat.html',
  styleUrls: ['../styles/boton-chat.css', './cabecera-chat.css'],
})
export class CabeceraChat {
  readonly solicitud = input.required<Offer>();
  readonly miId = input<number | null>(null);

  readonly verSolicitud = output<void>();
  readonly denunciar = output<void>();
  readonly actualizada = output<Offer>();
  readonly valorar = output<void>();

  protected readonly nombresEstado = NOMBRES_ESTADO_SOLICITUD;

  protected readonly soySolicitante = computed(() => this.solicitud().requester.id === this.miId());

  protected readonly otraPersona = computed<UserSummary>(() =>
    this.soySolicitante() ? this.solicitud().owner : this.solicitud().requester,
  );

  protected readonly perfil = computed<BookOwner | undefined>(() =>
    this.soySolicitante()
      ? this.solicitud().requested_book.owner
      : this.solicitud().offered_book?.owner,
  );

  protected readonly iniciales = computed(() =>
    this.otraPersona()
      .username.split(/\s+/)
      .slice(0, 2)
      .map((parte) => parte.charAt(0).toUpperCase())
      .join(''),
  );

  protected readonly etiquetaOfrecido = computed(() => (this.soySolicitante() ? 'Tu oferta' : 'Te ofrecen'));
  protected readonly etiquetaPedido = computed(() => (this.soySolicitante() ? 'Pides' : 'Te piden'));

  protected imagen(libro: OfferBookSummary): string | null {
    return libro.photos?.[0]?.url ?? libro.cover_url;
  }

  protected valoracion(media: number | null): string {
    return media === null ? 'Sin valoraciones' : `★ ${media.toFixed(1).replace('.', ',')}`;
  }
}
