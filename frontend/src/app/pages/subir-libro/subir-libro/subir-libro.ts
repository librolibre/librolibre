import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { Observable } from 'rxjs';
import { HeaderComponent } from '../../../components/header/header';
import { LibrosService } from '../../../core/libros.service';
import {AdminBook,BookInput,BookPhoto,Category,IsbnLookup,Language,} from '../../../core/models';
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
  private readonly ruta = inject(ActivatedRoute);

  protected readonly libroId = Number(this.ruta.snapshot.paramMap.get('id')) || null;
  protected readonly editando = this.libroId !== null;
  private readonly original = signal<AdminBook | null>(null);
  protected readonly cargandoLibro = signal(false);

  protected readonly idiomas = signal<Language[]>([]);
  protected readonly categorias = signal<Category[]>([]);
  protected readonly formatos = FORMATOS;
  protected readonly conservaciones = CONSERVACIONES;

  protected readonly portada = signal<string | null>(null);

  protected readonly archivos = signal<File[]>([]);
  protected readonly procesandoFotos = signal(false);
  protected readonly fotosExistentes = signal<BookPhoto[]>([]);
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

    if (this.libroId) {
      this.cargarLibro(this.libroId);
    }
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

  protected quitarFotoExistente(foto: BookPhoto): void {
    if (!this.libroId) {
      return;
    }
    this.libros.borrarFoto(this.libroId, foto.id).subscribe({
      next: () => this.fotosExistentes.update((lista) => lista.filter((f) => f.id !== foto.id)),
      error: () => this.errorEnvio.set('No se ha podido borrar la foto.'),
    });
  }

  protected publicar(): void {
    if (this.enviando() || this.procesandoFotos()) {
      return;
    }

    const yaGuardado = this.libroCreado();
    if (yaGuardado) {
      this.enviando.set(true);
      this.errorEnvio.set(null);
      this.subirFotosYSalir(yaGuardado);
      return;
    }

    if (this.formulario.invalid) {
      this.formulario.markAllAsTouched();
      return;
    }

    const v = this.formulario.getRawValue();
    const vacio = (texto: string) => texto.trim() || null;
    const original = this.original();

    const libro: BookInput = {
      isbn: vacio(v.isbn),
      title: v.title.trim(),
      author: v.author.trim(),
      publisher: vacio(v.publisher),
      publication_year: v.publication_year,
      publication_place: vacio(v.publication_place),
      edition_name: vacio(v.edition_name),
      page_count: v.page_count,
      dimensions: original?.dimensions ?? null,
      weight: original?.weight ?? null,
      defects: original?.defects.map((d) => d.code) ?? [],
      cover_url: this.portada(),
      categories: v.categories,
      language: v.language,
      binding_type: v.binding_type,
      condition: v.condition,
      is_donation: v.is_donation,
      notes: vacio(v.notes),
    };

    const peticion: Observable<AdminBook> = this.libroId
      ? this.libros.editar(this.libroId, libro)
      : this.libros.publicar(libro);

    this.enviando.set(true);
    this.errorEnvio.set(null);

    peticion.subscribe({
      next: (guardado) => {
        this.libroCreado.set(guardado);
        this.subirFotosYSalir(guardado);
      },
      error: (err: HttpErrorResponse) => {
        this.enviando.set(false);
        this.errorEnvio.set(err.error?.message ?? 'No se ha podido guardar el libro.');
      },
    });
  }

  private cargarLibro(id: number): void {
    this.cargandoLibro.set(true);
    this.libros.obtener(id).subscribe({
      next: (libro) => {
        this.cargandoLibro.set(false);
        if (!libro.is_mine) {
          this.errorEnvio.set('Solo puedes editar tus propios libros.');
          return;
        }
        this.original.set(libro);
        this.formulario.patchValue({
          isbn: libro.isbn ?? '',
          title: libro.title,
          notes: libro.notes ?? '',
          author: libro.author,
          publisher: libro.publisher ?? '',
          publication_year: libro.publication_year,
          publication_place: libro.publication_place ?? '',
          edition_name: libro.edition_name ?? '',
          page_count: libro.page_count,
          // The API returns { code, name }; the form works with codes
          categories: libro.categories.map((c) => c.code),
          language: libro.language.code,
          binding_type: libro.binding_type.code,
          condition: libro.condition.code,
          is_donation: libro.is_donation,
        });
        this.portada.set(libro.cover_url);
        this.fotosExistentes.set(libro.photos);
      },
      error: () => {
        this.cargandoLibro.set(false);
        this.errorEnvio.set('No se ha podido cargar el libro.');
      },
    });
  }

  private subirFotosYSalir(libro: AdminBook): void {
    const archivos = this.archivos();
    if (archivos.length === 0) {
      this.salir(libro);
      return;
    }

    this.libros.subirFotos(libro.id, archivos).subscribe({
      next: () => this.salir(libro),
      error: (err: HttpErrorResponse) => {
        this.enviando.set(false);
        this.errorEnvio.set(
          `El libro se ha guardado, pero las fotos no se han podido subir` +
            (err.error?.message ? `: ${err.error.message}` : '.') +
            ' Pulsa el botón para reintentarlo.',
        );
      },
    });
  }

  private salir(libro: AdminBook): void {
    if (this.editando) {
      this.router.navigate(['/perfil/catalogo']);
    } else {
      this.router.navigate(['/libros', libro.id]);
    }
  }
}