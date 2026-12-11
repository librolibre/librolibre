import { ComponentFixture, TestBed } from '@angular/core/testing';
import { LibroDetalle } from './libro-detalle';
import { AdminBook } from '../../../../core/models';

const libro: AdminBook = {
  id: 1,
  isbn: null,
  title: 'Obabakoak',
  author: 'Bernardo Atxaga',
  publisher: null,
  publication_year: null,
  edition_name: null,
  publication_place: null,
  page_count: null,
  dimensions: null,
  weight: null,
  cover_url: null,
  categories: [],
  language: { code: 'eu', name: 'Euskera' },
  binding_type: { code: 'paperback', name: 'Tapa blanda' },
  condition: { code: 'good', name: 'Bueno' },
  defects: [],
  is_donation: false,
  notes: null,
  photos: [],
  status: 'available',
  owner: { id: 1, username: 'Ane', photo_url: null },
  created_at: '2026-11-15T10:00:00Z',
  is_mine: false,
};

describe('LibroDetalle', () => {
  let component: LibroDetalle;
  let fixture: ComponentFixture<LibroDetalle>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [LibroDetalle],
    }).compileComponents();

    fixture = TestBed.createComponent(LibroDetalle);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('libro', libro);
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
