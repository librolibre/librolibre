import { Component, inject, output, signal } from '@angular/core';
import { ControlContainer, ReactiveFormsModule } from '@angular/forms';
import { LibrosService } from '../../../core/libros.service';
import { IsbnLookup } from '../../../core/models';
import { EscanerIsbn } from '../escaner-isbn/escaner-isbn';
import { esIsbnValido, limpiarIsbn } from '../utils/isbn';

interface Aviso {
  tipo: 'ok' | 'error';
  texto: string;
}

@Component({
  selector: 'app-buscador-isbn',
  imports: [ReactiveFormsModule, EscanerIsbn],
  templateUrl: './buscador-isbn.html',
  styleUrls: ['../styles/formulario.css', './buscador-isbn.css'],
  viewProviders: [
    { provide: ControlContainer, useFactory: () => inject(ControlContainer, { skipSelf: true }) },
  ],
})
export class BuscadorIsbn {
  readonly encontrado = output<IsbnLookup>();

  private readonly libros = inject(LibrosService);
  private readonly contenedor = inject(ControlContainer);

  protected readonly buscando = signal(false);
  protected readonly escaneando = signal(false);
  protected readonly aviso = signal<Aviso | null>(null);

  protected alLeer(isbn: string): void {
    this.escaneando.set(false);
    this.contenedor.control?.get('isbn')?.setValue(isbn);
    this.buscar(isbn);
  }

  protected buscar(isbn: string): void {
    if (this.buscando()) {
      return;
    }
    const limpio = limpiarIsbn(isbn);
    if (!esIsbnValido(limpio)) {
      this.aviso.set({
        tipo: 'error',
        texto: 'Este ISBN no es válido. Revisa que esté bien escrito.',
      });
      return;
    }

    this.buscando.set(true);
    this.aviso.set(null);

    this.libros.buscarPorIsbn(limpio).subscribe({
      next: (resultado) => {
        this.buscando.set(false);
        if (!resultado.found) {
          this.aviso.set({
            tipo: 'error',
            texto: 'No hemos encontrado este ISBN. Puedes rellenar los datos a mano.',
          });
          return;
        }
        this.encontrado.emit({ ...resultado, isbn: limpio });
        this.aviso.set({ tipo: 'ok', texto: 'Datos rellenados. Revísalos antes de publicar.' });
      },
      error: () => {
        this.buscando.set(false);
        this.aviso.set({
          tipo: 'error',
          texto: 'No se ha podido buscar el ISBN. Rellena los datos a mano.',
        });
      },
    });
  }
}