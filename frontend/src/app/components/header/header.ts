import { Component, OnInit, inject, signal } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth.service';
import { BusquedaService } from '../../core/busqueda.service';

@Component({
  imports: [RouterLink],
  selector: 'app-header',
  styleUrl: './header.css',
  templateUrl: './header.html',
})
export class HeaderComponent implements OnInit {
  protected readonly auth = inject(AuthService);
  private readonly busqueda = inject(BusquedaService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  protected readonly menuAbierto = signal(false);
  protected readonly fotoRota = signal(false);
  protected readonly terminoBusqueda = signal('');

  ngOnInit(): void {
    this.route.queryParamMap.subscribe((params) => {
      this.terminoBusqueda.set(params.get('q') ?? '');
    });
  }

  protected onInput(event: Event): void {
    this.terminoBusqueda.set((event.target as HTMLInputElement).value);
  }

  protected buscar(event: Event): void {
    event.preventDefault();
    const q = this.terminoBusqueda().trim();

    const destino = this.router.createUrlTree(['/catalogo'], {
      queryParams: { q: q || null },
      queryParamsHandling: 'merge',
    });

    // Si la URL no cambia, el catálogo no recarga: no se muestra el spinner
    if (this.router.serializeUrl(destino) === this.router.url) return;

    // El catálogo apaga el spinner cuando llegan los resultados
    this.busqueda.buscando.set(true);
    this.router.navigateByUrl(destino).then(
      (navegado) => {
        if (!navegado) this.busqueda.buscando.set(false);
      },
      () => this.busqueda.buscando.set(false),
    );
  }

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
