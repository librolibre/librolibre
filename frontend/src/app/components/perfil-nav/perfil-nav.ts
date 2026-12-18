import { Component, computed, input } from '@angular/core';
import { RouterLink, RouterLinkActive } from '@angular/router';

@Component({
  selector: 'app-perfil-nav',
  imports: [RouterLink, RouterLinkActive],
  templateUrl: './perfil-nav.html',
  styleUrl: './perfil-nav.css',
})
export class PerfilNav {
  readonly userId = input<number | null>(null);

  protected readonly esPropio = computed(() => !this.userId());
  protected readonly base = computed(() =>
    this.userId() ? `/usuarios/${this.userId()}` : '/perfil',
  );
}
