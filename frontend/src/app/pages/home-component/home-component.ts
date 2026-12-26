import { Component, OnInit, inject, signal } from '@angular/core';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { LibroCard } from '../../components/libro-card/libro-card';
import { CatalogService } from '../../core/catalog.service';
import { CatalogBook } from '../../core/models';
import { Libro } from '../../interfaces/libro';

/** The previous front page: no route uses it any more (see index-beta). */
@Component({
  imports: [HeaderComponent, LibroCard, Footer, RouterLink],
  selector: 'app-home-component',
  styleUrl: './home-component.css',
  templateUrl: './home-component.html',
})
export class HomeComponent implements OnInit {
  private readonly catalogService = inject(CatalogService);

  protected readonly suspended =
    inject(ActivatedRoute).snapshot.queryParamMap.get('error') === 'suspended';

  protected readonly libros = signal<Libro[]>([]);
  protected readonly cargando = signal(true);

  ngOnInit(): void {
    this.catalogService.getBooks().subscribe({
      next: (res) => {
        const mapeados: Libro[] = res.data.slice(0, 3).map((book: CatalogBook) => ({
          id: book.id,
          titulo: book.title,
          genero: book.categories?.map((c) => c.name).join(', ') || 'General',
          portada: book.cover_image_url ?? book.cover_url ?? book.photos?.[0]?.url ?? null,
        }));
        this.libros.set(mapeados);
        this.cargando.set(false);
      },
      error: () => {
        this.cargando.set(false);
      },
    });
  }
}
