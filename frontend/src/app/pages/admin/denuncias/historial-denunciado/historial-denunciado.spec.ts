import { ComponentFixture, TestBed } from '@angular/core/testing';
import { HistorialDenunciado } from './historial-denunciado';

describe('HistorialDenunciado', () => {
  let component: HistorialDenunciado;
  let fixture: ComponentFixture<HistorialDenunciado>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [HistorialDenunciado],
    }).compileComponents();

    fixture = TestBed.createComponent(HistorialDenunciado);
    component = fixture.componentInstance;
    fixture.componentRef.setInput('historial', []);
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});