import { Component } from '@angular/core';
import { RouterLink, RouterLinkActive } from '@angular/router';

@Component({
  selector: 'app-perfil-nav',
  imports: [RouterLink, RouterLinkActive],
  templateUrl: './perfil-nav.html',
  styleUrl: './perfil-nav.css',
})
export class PerfilNav {}
