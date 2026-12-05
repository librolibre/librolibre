import { Component, inject } from '@angular/core';
import { AvisoService } from '../../../../core/aviso.service';

@Component({
  selector: 'app-admin-aviso',
  templateUrl: './admin-aviso.html',
  styleUrl: './admin-aviso.css',
})
export class AdminAviso {
  protected readonly avisos = inject(AvisoService);
}