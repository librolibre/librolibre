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
  cover_image_url: null,
  categories: [],
  language: 'eu',
  binding_type: 'paperback',
  condition: 'good',
  defects: [],
  is_donation: false,
  notes: null,
  photos: [],
  status: 'available',
  owner: { id: 1, username: 'Ane', photo_url: null },
  created_at: '2026-11-15T10:00:00Z',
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
