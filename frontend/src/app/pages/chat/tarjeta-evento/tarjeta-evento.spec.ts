import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Message } from '../../../core/models';
import { TarjetaEvento } from './tarjeta-evento';

const MENSAJE = {
  id: 1,
  sender_id: 3,
  type: 'text',
  body: null,
  payload: null,
  created_at: '2026-12-25T20:52:00Z',
} as unknown as Message;

describe('TarjetaEvento', () => {
  let fixture: ComponentFixture<TarjetaEvento>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({ imports: [TarjetaEvento] }).compileComponents();
    fixture = TestBed.createComponent(TarjetaEvento);
    fixture.componentRef.setInput('mensaje', MENSAJE);
    fixture.detectChanges();
  });

  it('should create', () => {
    expect(fixture.componentInstance).toBeTruthy();
  });
});
