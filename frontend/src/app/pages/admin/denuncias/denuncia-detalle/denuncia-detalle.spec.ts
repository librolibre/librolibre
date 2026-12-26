import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { AdminReport } from '../../../../core/models';
import { DenunciaDetalle } from './denuncia-detalle';

const denuncia: AdminReport = {
  id: 1,
  reporter: { id: 2, username: 'Ane', photo_url: null },
  reported_user: {
    id: 3,
    username: 'Jon',
    photo_url: null,
    email: 'jon@demo.librolibre.test',
    status: 'active',
    role: 'user',
    created_at: '2026-11-15T10:00:00Z',
    books_count: 0,
    average_rating: null,
    strikes: 0,
  },
  reason: 'spam',
  description: null,
  offer_id: null,
  status: 'open',
  resolution: null,
  created_at: '2026-12-25T10:00:00Z',
};

describe('DenunciaDetalle', () => {
  let component: DenunciaDetalle;
  let fixture: ComponentFixture<DenunciaDetalle>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [DenunciaDetalle],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();

    fixture = TestBed.createComponent(DenunciaDetalle);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('denuncia', denuncia);
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});