import { ComponentFixture, TestBed } from '@angular/core/testing';
import { CajaMensaje } from './caja-mensaje';

describe('CajaMensaje', () => {
  let component: CajaMensaje;
  let fixture: ComponentFixture<CajaMensaje>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [CajaMensaje],
    }).compileComponents();

    fixture = TestBed.createComponent(CajaMensaje);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
