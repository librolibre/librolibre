import { DatePipe } from '@angular/common';
import { Component, ElementRef, HostListener, inject, input, signal } from '@angular/core';
import { Params, Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth.service';
import { ChatService } from '../../core/chat.service';
import { AppNotification } from '../../core/models';
import { NotificacionesService } from '../../core/notificaciones.service';
import { SearchBox } from '../search-box/search-box';

@Component({
  imports: [RouterLink, DatePipe, SearchBox],
  selector: 'app-header',
  styleUrl: './header.css',
  templateUrl: './header.html',
})
export class HeaderComponent {
  /** Text of the login button. */
  readonly accessLabel = input('Registro | Inicio sesión');

  protected readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly chat = inject(ChatService);

  protected readonly menuAbierto = signal(false);
  protected readonly fotoRota = signal(false);

  protected readonly notifService = inject(NotificacionesService);
  private readonly elRef = inject(ElementRef);

  protected readonly menuNotifAbierto = signal(false);

  protected toggleMenu(): void {
    this.menuNotifAbierto.set(false);
    this.menuAbierto.update((abierto) => !abierto);
  }
  ngOnInit(): void {
    if (this.auth.user()) {
      this.notifService.iniciarPolling();
    }
  }

  ngOnDestroy(): void {
    this.notifService.detenerPolling();
  }

  protected toggleNotificaciones(): void {
    this.menuAbierto.set(false);
    const abrir = !this.menuNotifAbierto();
    this.menuNotifAbierto.set(abrir);
    if (abrir) {
      this.notifService.cargarLista(1).subscribe();
    }
  }

  protected logout(): void {
    this.menuAbierto.set(false);
    const goHome = () => this.router.navigateByUrl('/');
    this.auth.logout().subscribe({ complete: goHome, error: goHome });
  }

  protected alPulsarNotificacion(n: AppNotification): void {
    if (!n.read_at) this.notifService.marcarLeida(n.id).subscribe({ error: () => undefined });

    const { resource, id } = n.link;
    if (resource === 'chat') this.ir(['/mensajes', id]);
    else if (resource === 'book') this.ir(['/libros', id]);
    else if (resource === 'offer' && id) this.abrirSolicitud(n.type, id);
    else if (n.type === 'rating_published') this.ir(['/perfil/valoraciones']);
    else if (n.type === 'report_resolved') this.ir(['/usuarios', id]);
    // Un strike (strike_received) no abre nada: el aviso ya lo explica todo
  }

  /** Lleva adonde se puede responder o valorar; si ya no se puede, a la conversación. */
  private abrirSolicitud(tipo: string, id: number): void {
    const abrirChat = () => this.ir(['/mensajes', id]);

    if (!['offer_received', 'counteroffer_received', 'exchange_completed'].includes(tipo)) {
      abrirChat();
      return;
    }

    this.chat.offer(id).subscribe({
      next: (s) => {
        const otra = s.requester.id === this.auth.user()?.id ? s.owner : s.requester;

        if (tipo === 'offer_received' && s.status === 'pending') {
          this.ir(['/perfil/ofertas'], { book_id: s.requested_book.id });
        } else if (tipo === 'counteroffer_received' && s.status === 'counteroffer') {
          this.ir(['/perfil/ofertas'], { book_id: s.offered_book?.id });
        } else if (tipo === 'exchange_completed' && s.can_rate && otra.id) {
          this.ir(['/usuarios', otra.id, 'valoraciones'], { valorar: id });
        } else {
          abrirChat();
        }
      },
      error: abrirChat,
    });
  }

  /** 'reload': si ya estamos en esa página, se vuelve a cargar en vez de no hacer nada. */
  private ir(ruta: unknown[], queryParams: Params = {}): void {
    this.menuNotifAbierto.set(false);
    this.router.navigate(ruta, { queryParams, onSameUrlNavigation: 'reload' });
  }

  protected marcarTodas(): void {
    if (this.notifService.noLeidas() === 0) return;
    this.notifService.marcarTodasLeidas().subscribe();
  }

  @HostListener('document:click', ['$event'])
  onClickFuera(event: Event): void {
    if (!this.elRef.nativeElement.contains(event.target)) {
      this.menuNotifAbierto.set(false);
      this.menuAbierto.set(false);
    }
  }
}
