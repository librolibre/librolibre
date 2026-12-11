import { Component, DestroyRef, computed, inject, input, output, signal } from '@angular/core';
import { BookPhoto } from '../../../core/models';
import { reducirFoto } from '../utils/reducir-foto';

interface FotoElegida {
  archivo: File;
  url: string;
}

const MAX_BYTES_FOTO = 2 * 1024 * 1024; 

@Component({
  selector: 'app-selector-fotos',
  templateUrl: './selector-fotos.html',
  styleUrls: ['../styles/formulario.css', './selector-fotos.css'],
})
export class SelectorFotos {
  readonly existentes = input<BookPhoto[]>([]);

  readonly cambiar = output<File[]>();
  readonly procesando = output<boolean>();
  readonly quitarExistente = output<BookPhoto>();

  private readonly destroyRef = inject(DestroyRef);

  protected readonly maxFotos = 5;
  protected readonly fotos = signal<FotoElegida[]>([]);
  protected readonly arrastrando = signal(false);
  protected readonly ocupado = signal(false);
  protected readonly aviso = signal<string | null>(null);

  protected readonly huecos = computed(
    () => this.maxFotos - this.existentes().length - this.fotos().length,
  );

  constructor() {
    this.destroyRef.onDestroy(() => this.fotos().forEach((f) => URL.revokeObjectURL(f.url)));
  }

  protected alSeleccionar(evento: Event): void {
    const input = evento.target as HTMLInputElement;
    this.anadirFotos(input.files);
    input.value = '';
  }

  protected alArrastrar(evento: DragEvent): void {
    evento.preventDefault();
    this.arrastrando.set(true);
  }

  protected alSoltar(evento: DragEvent): void {
    evento.preventDefault();
    this.arrastrando.set(false);
    this.anadirFotos(evento.dataTransfer?.files ?? null);
  }

  protected quitarFoto(indice: number): void {
    URL.revokeObjectURL(this.fotos()[indice].url);
    this.fotos.update((lista) => lista.filter((_, i) => i !== indice));
    this.aviso.set(null);
    this.emitir();
  }

  private async anadirFotos(archivos: FileList | null): Promise<void> {
    if (!archivos) {
      return;
    }
    const todas = Array.from(archivos);
    const imagenes = todas.filter((archivo) => archivo.type.startsWith('image/'));
    const aProcesar = imagenes.slice(0, Math.max(0, this.huecos()));

    this.ocupado.set(true);
    this.procesando.emit(true);

    const nuevas: FotoElegida[] = [];
    let fallidas = todas.length - imagenes.length;

    for (const archivo of aProcesar) {
      try {
        const reducida = await reducirFoto(archivo);
        if (reducida.size <= MAX_BYTES_FOTO) {
          nuevas.push({ archivo: reducida, url: URL.createObjectURL(reducida) });
        } else {
          fallidas++;
        }
      } catch {
        fallidas++;
      }
    }

    this.fotos.update((lista) => [...lista, ...nuevas]);
    this.ocupado.set(false);
    this.procesando.emit(false);
    this.emitir();

    if (fallidas > 0) {
      this.aviso.set('Alguna foto no se ha podido añadir. Prueba con otra imagen.');
    } else if (aProcesar.length < imagenes.length) {
      this.aviso.set(`Máximo ${this.maxFotos} fotos por libro.`);
    } else {
      this.aviso.set(null);
    }
  }

  private emitir(): void {
    this.cambiar.emit(this.fotos().map((f) => f.archivo));
  }
}
