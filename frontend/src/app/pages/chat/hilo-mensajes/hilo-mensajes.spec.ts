import { ComponentFixture, TestBed } from '@angular/core/testing';
import { HiloMensajes } from './hilo-mensajes';

describe('HiloMensajes', () => {
  let component: HiloMensajes;
  let fixture: ComponentFixture<HiloMensajes>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [HiloMensajes],
    }).compileComponents();

    fixture = TestBed.createComponent(HiloMensajes);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
