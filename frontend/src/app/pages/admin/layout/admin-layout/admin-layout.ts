import { Component } from '@angular/core';
import {RouterLink, RouterLinkActive, RouterOutlet} from '@angular/router';
import { AdminAviso } from '../../shared/admin-aviso/admin-aviso';


/**Panel Admin sidebar black colour */
@Component({
  imports: [AdminAviso, RouterLink, RouterLinkActive, RouterOutlet],
  selector: 'app-admin-layout',
  styleUrl: './admin-layout.css',
  templateUrl: './admin-layout.html',
})
export class AdminLayout {}
