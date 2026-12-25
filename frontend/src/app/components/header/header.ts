import { DatePipe } from '@angular/common';
import { Component, ElementRef, HostListener, inject, input, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth.service';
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
    const navegar = () => {
      this.menuNotifAbierto.set(false);
      const { resource, id } = n.link ?? {};

      if (resource === 'chat' && id) {
        this.router.navigate(['/ofertas', id, 'chat']);
      } else if (resource === 'offer') {
        this.router.navigate(['/perfil/ofertas']);
      } else if (resource === 'book' && id) {
        this.router.navigate(['/libros', id]);
      } else if (resource === 'profile') {
        this.router.navigate(id ? ['/perfil', id] : ['/perfil']);
      } else {
        this.router.navigate(['/perfil/ofertas']);
      }
    };

    if (!n.read_at) {
      this.notifService.marcarLeida(n.id).subscribe({ next: navegar, error: navegar });
    } else {
      navegar();
    }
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
