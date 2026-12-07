import { Component, inject, input, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../../../../core/auth.service';
import { AdminAvatar } from '../admin-avatar/admin-avatar';

@Component({
  selector: 'app-admin-header',
  imports: [AdminAvatar, RouterLink],
  templateUrl: './admin-header.html',
  styleUrl: './admin-header.css',
  host: {
    '(document:keydown.escape)': 'menuAbierto.set(false)',
  },
})
export class AdminHeader {
  readonly titulo = input.required<string>();
  readonly subtitulo = input('');

  protected readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly menuAbierto = signal(false);

  protected toggleMenu(): void {
    this.menuAbierto.update((abierto) => !abierto);
  }

  protected cerrarSesion(): void {
    this.menuAbierto.set(false);
    const irAlInicio = () => this.router.navigateByUrl('/');
    this.auth.logout().subscribe({ complete: irAlInicio, error: irAlInicio });
  }
}