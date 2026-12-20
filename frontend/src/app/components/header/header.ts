import { Component, inject, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth.service';
import { SearchBox } from '../search-box/search-box';

@Component({
  imports: [RouterLink, SearchBox],
  selector: 'app-header',
  styleUrl: './header.css',
  templateUrl: './header.html',
})
export class HeaderComponent {
  protected readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly menuAbierto = signal(false);
  protected readonly fotoRota = signal(false);

  protected toggleMenu(): void {
    this.menuAbierto.update((abierto) => !abierto);
  }

  protected logout(): void {
    this.menuAbierto.set(false);
    // this.auth.logout();
    // Sin subscribe la petición no se enviaba y la sesión seguía abierta; igual que en el perfil - Laurence
    const goHome = () => this.router.navigateByUrl('/');
    this.auth.logout().subscribe({ complete: goHome, error: goHome });
  }
}
