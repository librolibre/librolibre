import { ComponentFixture, TestBed } from '@angular/core/testing';
import { AdminAviso } from './admin-aviso';

describe('AdminAviso', () => {
  let component: AdminAviso;
  let fixture: ComponentFixture<AdminAviso>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [AdminAviso],
    }).compileComponents();

    fixture = TestBed.createComponent(AdminAviso);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
