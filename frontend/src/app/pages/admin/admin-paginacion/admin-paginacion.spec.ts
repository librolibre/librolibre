import { ComponentFixture, TestBed } from '@angular/core/testing';
import { AdminPaginacion } from './admin-paginacion';

describe('AdminPaginacion', () => {
  let component: AdminPaginacion;
  let fixture: ComponentFixture<AdminPaginacion>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [AdminPaginacion],
    }).compileComponents();

    fixture = TestBed.createComponent(AdminPaginacion);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
