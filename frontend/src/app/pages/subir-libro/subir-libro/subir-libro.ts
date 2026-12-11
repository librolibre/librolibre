import { HttpErrorResponse } from '@angular/common/http';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { HeaderComponent } from '../../../components/header/header';
import { LibrosService } from '../../../core/libros.service';
import { AdminBook, BookInput, Category, CodigoNombre, Language } from '../../../core/models';
import { ReferenceDataService } from '../../../core/reference-data.service';
import { reducirFoto } from './reducir-foto';

interface FotoElegida {
  archivo: File;
  url: string;
}

interface Aviso {
  tipo: 'ok' | 'error';
  texto: string;
}

const MAX_BYTES_FOTO = 2 * 1024 * 1024; // 2 MB, the back's limit

@Component({
  selector: 'app-subir-libro',
  imports: [ReactiveFormsModule, HeaderComponent],
  templateUrl: './subir-libro.html',
  styleUrl: './subir-libro.css',
})
export class SubirLibro {
  private readonly fb = inject(FormBuilder);
  private readonly referencia = inject(ReferenceDataService);
  private readonly libros = inject(LibrosService);
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);

  // Desplegables que vienen del back
  protected readonly idiomas = signal<Language[]>([]);
  protected readonly categorias = signal<Category[]>([]);

  // El back no tiene endpoint para estos (códigos sacados del Swagger)
  protected readonly formatos: CodigoNombre[] = [
    { code: 'paperback', name: 'Tapa blanda' },
    { code: 'hardcover', name: 'Tapa dura' },
    { code: 'pocket', name: 'Bolsillo' },
    { code: 'other', name: 'Otro' },
  ];
  protected readonly conservaciones: CodigoNombre[] = [
    { code: 'new', name: 'Nuevo' },
    { code: 'like_new', name: 'Como nuevo' },
    { code: 'very_good', name: 'Muy bueno' },
    { code: 'good', name: 'Bueno' },
    { code: 'acceptable', name: 'Aceptable' },
  ];

  // ISBN
  protected readonly buscandoIsbn = signal(false);
  protected readonly avisoIsbn = signal<Aviso | null>(null);
  /** Cover found by ISBN; sent as cover_url when publishing. */
  protected readonly portada = signal<string | null>(null);

  // Fotos
  protected readonly maxFotos = 5;
  protected readonly fotos = signal<FotoElegida[]>([]);
  protected readonly arrastrando = signal(false);
  protected readonly procesandoFotos = signal(false);
  protected readonly avisoFotos = signal<string | null>(null);

  // Envío
  protected readonly enviando = signal(false);
  protected readonly errorEnvio = signal<string | null>(null);
  /** Set once the book exists, so a retry only uploads the photos again. */
  protected readonly libroCreado = signal<AdminBook | null>(null);

  protected readonly formulario = this.fb.nonNullable.group({
    isbn: [''],
    title: ['', [Validators.required, Validators.maxLength(255)]],
    notes: ['', Validators.maxLength(500)],
    author: ['', [Validators.required, Validators.maxLength(255)]],
    publisher: ['', Validators.maxLength(255)],
    publication_year: [
      null as number | null,
      [Validators.min(1000), Validators.max(new Date().getFullYear())],
    ],
    publication_place: ['', Validators.maxLength(255)],
    edition_name: ['', Validators.maxLength(255)],
    page_count: [null as number | null, Validators.min(1)],
    categories: [[] as string[], Validators.required],
    language: ['es', Validators.required],
    binding_type: ['', Validators.required],
    condition: ['', Validators.required],
    is_donation: [false],
  });

  constructor() {
    this.referencia.getLanguages().subscribe((lista) => this.idiomas.set(lista));
    this.referencia.getCategories().subscribe((lista) => this.categorias.set(lista));

    // Free the preview URLs when leaving the page
    this.destroyRef.onDestroy(() => this.fotos().forEach((f) => URL.revokeObjectURL(f.url)));
  }

  protected toggleCategoria(code: string): void {
    const control = this.formulario.controls.categories;
    const actuales = control.value;
    control.setValue(
      actuales.includes(code) ? actuales.filter((c) => c !== code) : [...actuales, code],
    );
    control.markAsTouched();
  }

  // ---- ISBN ----

  protected buscarIsbn(): void {
    if (this.buscandoIsbn()) {
      return;
    }
    const limpio = this.formulario.controls.isbn.value.replace(/[\s-]/g, '');
    if (!/^(\d{9}[\dXx]|\d{13})$/.test(limpio)) {
      this.avisoIsbn.set({ tipo: 'error', texto: 'El ISBN debe tener 10 o 13 cifras.' });
      return;
    }

    this.buscandoIsbn.set(true);
    this.avisoIsbn.set(null);

    this.libros.buscarPorIsbn(limpio).subscribe({
      next: (resultado) => {
        this.buscandoIsbn.set(false);
        if (!resultado.found) {
          this.avisoIsbn.set({
            tipo: 'error',
            texto: 'No hemos encontrado este ISBN. Puedes rellenar los datos a mano.',
          });
          return;
        }

        // Only overwrite what Open Library actually returned
        const actual = this.formulario.getRawValue();
        this.formulario.patchValue({
          isbn: limpio,
          title: resultado.title ?? actual.title,
          author: resultado.author ?? actual.author,
          publisher: resultado.publisher ?? actual.publisher,
          publication_year: resultado.publication_year ?? actual.publication_year,
          page_count: resultado.page_count ?? actual.page_count,
        });
        this.portada.set(resultado.cover_url ?? null);
        this.avisoIsbn.set({ tipo: 'ok', texto: 'Datos rellenados. Revísalos antes de publicar.' });
      },
      error: () => {
        this.buscandoIsbn.set(false);
        this.avisoIsbn.set({
          tipo: 'error',
          texto: 'No se ha podido buscar el ISBN. Rellena los datos a mano.',
        });
      },
    });
  }

  // ---- Fotos ----

  protected alSeleccionar(evento: Event): void {
    const input = evento.target as HTMLInputElement;
    this.anadirFotos(input.files);
    input.value = ''; // so the same photo can be chosen again after removing it
  }

  protected alArrastrar(evento: DragEvent): void {
    evento.preventDefault(); // without this, the browser opens the image instead of dropping it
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
    this.avisoFotos.set(null);
  }

  private async anadirFotos(archivos: FileList | null): Promise<void> {
    if (!archivos) {
      return;
    }
    const todas = Array.from(archivos); // copy now: the input is cleared right after
    const imagenes = todas.filter((archivo) => archivo.type.startsWith('image/'));
    const huecos = this.maxFotos - this.fotos().length;
    const aProcesar = imagenes.slice(0, huecos);

    this.procesandoFotos.set(true);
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
        fallidas++; // format the browser cannot read
      }
    }

    this.procesandoFotos.set(false);
    this.fotos.update((lista) => [...lista, ...nuevas]);

    if (fallidas > 0) {
      this.avisoFotos.set('Alguna foto no se ha podido añadir. Prueba con otra imagen.');
    } else if (aProcesar.length < imagenes.length) {
      this.avisoFotos.set(`Máximo ${this.maxFotos} fotos por libro.`);
    } else {
      this.avisoFotos.set(null);
    }
  }

  // ---- Publicar ----

  protected publicar(): void {
    if (this.enviando() || this.procesandoFotos()) {
      return;
    }

    // The book already exists: only retry the photos
    const yaCreado = this.libroCreado();
    if (yaCreado) {
      this.enviando.set(true);
      this.errorEnvio.set(null);
      this.subirFotosYSalir(yaCreado);
      return;
    }

    if (this.formulario.invalid) {
      this.formulario.markAllAsTouched();
      return;
    }

    const v = this.formulario.getRawValue();
    const vacio = (texto: string) => texto.trim() || null;

    const libro: BookInput = {
      isbn: vacio(v.isbn),
      title: v.title.trim(),
      author: v.author.trim(),
      publisher: vacio(v.publisher),
      publication_year: v.publication_year,
      publication_place: vacio(v.publication_place),
      edition_name: vacio(v.edition_name),
      page_count: v.page_count,
      dimensions: null,
      weight: null,
      cover_url: this.portada(),
      categories: v.categories,
      language: v.language,
      binding_type: v.binding_type,
      condition: v.condition,
      defects: [],
      is_donation: v.is_donation,
      notes: vacio(v.notes),
    };

    this.enviando.set(true);
    this.errorEnvio.set(null);

    this.libros.publicar(libro).subscribe({
      next: (creado) => {
        this.libroCreado.set(creado);
        this.subirFotosYSalir(creado);
      },
      error: (err: HttpErrorResponse) => {
        this.enviando.set(false);
        this.errorEnvio.set(err.error?.message ?? 'No se ha podido publicar el libro.');
      },
    });
  }

  private subirFotosYSalir(libro: AdminBook): void {
    const archivos = this.fotos().map((f) => f.archivo);
    if (archivos.length === 0) {
      this.router.navigate(['/libros', libro.id]);
      return;
    }

    this.libros.subirFotos(libro.id, archivos).subscribe({
      next: () => this.router.navigate(['/libros', libro.id]),
      error: (err: HttpErrorResponse) => {
        this.enviando.set(false);
        this.errorEnvio.set(
          `El libro se ha publicado, pero las fotos no se han podido subir` +
            (err.error?.message ? `: ${err.error.message}` : '.') +
            ' Pulsa el botón para reintentarlo.',
        );
      },
    });
  }
}