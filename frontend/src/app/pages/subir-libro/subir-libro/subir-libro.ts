import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { HeaderComponent } from '../../../components/header/header';
import { LibrosService } from '../../../core/libros.service';
import {AdminBook,BookInput,Category,CodigoNombre,IsbnLookup,Language} from '../../../core/models';
import { ReferenceDataService } from '../../../core/reference-data.service';
import { BuscadorIsbn } from '../buscador-isbn/buscador-isbn';
import { SelectorFotos } from '../selector-fotos/selector-fotos';
import { CONSERVACIONES, FORMATOS } from '../utils/opciones-libro';

@Component({
  selector: 'app-subir-libro',
  imports: [ReactiveFormsModule, HeaderComponent, BuscadorIsbn, SelectorFotos],
  templateUrl: './subir-libro.html',
  styleUrls: ['../styles/formulario.css', './subir-libro.css'],
})
export class SubirLibro {
  private readonly fb = inject(FormBuilder);
  private readonly referencia = inject(ReferenceDataService);
  private readonly libros = inject(LibrosService);
  private readonly router = inject(Router);

  protected readonly formatos = FORMATOS;
  protected readonly conservaciones = CONSERVACIONES;


  protected readonly idiomas = signal<Language[]>([]);
  protected readonly categorias = signal<Category[]>([]);


  protected readonly portada = signal<string | null>(null);


  protected readonly archivos = signal<File[]>([]);
  protected readonly procesandoFotos = signal(false);


  protected readonly enviando = signal(false);
  protected readonly errorEnvio = signal<string | null>(null);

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
  }

  protected toggleCategoria(code: string): void {
    const control = this.formulario.controls.categories;
    const actuales = control.value;
    control.setValue(
      actuales.includes(code) ? actuales.filter((c) => c !== code) : [...actuales, code],
    );
    control.markAsTouched();
  }


  protected rellenarConIsbn(resultado: IsbnLookup): void {
    const actual = this.formulario.getRawValue();
    this.formulario.patchValue({
      isbn: resultado.isbn,
      title: resultado.title ?? actual.title,
      author: resultado.author ?? actual.author,
      publisher: resultado.publisher ?? actual.publisher,
      publication_year: resultado.publication_year ?? actual.publication_year,
      page_count: resultado.page_count ?? actual.page_count,
    });
    this.portada.set(resultado.cover_url ?? null);
  }

  protected publicar(): void {
    if (this.enviando() || this.procesandoFotos()) {
      return;
    }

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
    const archivos = this.archivos();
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