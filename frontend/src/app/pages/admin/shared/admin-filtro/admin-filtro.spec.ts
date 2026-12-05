import { ComponentFixture, TestBed } from '@angular/core/testing';
import { AdminFiltro } from './admin-filtro';

describe('AdminFiltro', () => {
  let component: AdminFiltro;
  let fixture: ComponentFixture<AdminFiltro>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [AdminFiltro],
    }).compileComponents();

    fixture = TestBed.createComponent(AdminFiltro);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('opciones', []);
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
