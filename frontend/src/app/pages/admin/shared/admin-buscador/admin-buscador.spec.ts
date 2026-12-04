import { ComponentFixture, TestBed } from '@angular/core/testing';
import { AdminBuscador } from './admin-buscador';

describe('AdminBuscador', () => {
  let component: AdminBuscador;
  let fixture: ComponentFixture<AdminBuscador>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [AdminBuscador],
    }).compileComponents();

    fixture = TestBed.createComponent(AdminBuscador);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
