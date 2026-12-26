import { ComponentFixture, TestBed } from '@angular/core/testing';
import { HiloMensajes } from './hilo-mensajes';

describe('HiloMensajes', () => {
  let fixture: ComponentFixture<HiloMensajes>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({ imports: [HiloMensajes] }).compileComponents();
    fixture = TestBed.createComponent(HiloMensajes);
    fixture.componentRef.setInput('mensajes', []);
    fixture.componentRef.setInput('miId', 3);
    fixture.detectChanges();
  });

  it('should create', () => {
    expect(fixture.componentInstance).toBeTruthy();
  });
});