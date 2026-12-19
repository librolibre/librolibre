import { Component, computed, inject, input } from '@angular/core';
import { toObservable, toSignal } from '@angular/core/rxjs-interop';
import { RouterLink, RouterLinkActive } from '@angular/router';
import { catchError, of, switchMap } from 'rxjs';
import { OwnUser } from '../../core/models';
import { PerfilService } from '../../core/perfil.service';

@Component({
  selector: 'app-perfil-nav',
  imports: [RouterLink, RouterLinkActive],
  templateUrl: './perfil-nav.html',
  styleUrl: './perfil-nav.css',
})
export class PerfilNav {
  private readonly perfilService = inject(PerfilService);

  readonly userId = input<number | null>(null);

  protected readonly esPropio = computed(() => !this.userId());
  protected readonly base = computed(() =>
    this.userId() ? `/usuarios/${this.userId()}` : '/perfil',
  );

  /** Perfil del otro usuario (solo se pide cuando no es el propio). */
  private readonly otroUsuario = toSignal(
    toObservable(this.userId).pipe(
      switchMap((id) =>
        id ? this.perfilService.getUser(id).pipe(catchError(() => of(null))) : of(null),
      ),
    ),
    { initialValue: null as OwnUser | null },
  );

  /** Usuario visitado cuyo avatar se muestra (en el perfil propio no se muestra foto). */
  protected readonly usuario = this.otroUsuario;
}
