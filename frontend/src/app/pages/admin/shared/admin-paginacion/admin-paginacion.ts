import { Component, input, output } from '@angular/core';
import {Paginated} from '../../../../core/models';

@Component({
  imports: [],
  selector: 'app-admin-paginacion',
  styleUrl: './admin-paginacion.css',
  templateUrl: './admin-paginacion.html',
})
export class AdminPaginacion {
  readonly meta = input<Paginated<unknown>['meta'] | null>(null);
  readonly irA = output<number>();
}
