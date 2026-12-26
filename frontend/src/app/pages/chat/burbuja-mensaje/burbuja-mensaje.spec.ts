import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Message } from '../../../core/models';
import { BurbujaMensaje } from './burbuja-mensaje';

const MENSAJE = {
  id: 1,
  sender_id: 3,
  type: 'text',
  body: 'Hola Nerea!',
  payload: null,
  created_at: '2026-12-25T20:53:00Z',
} as unknown as Message;

describe('BurbujaMensaje', () => {
  let fixture: ComponentFixture<BurbujaMensaje>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({ imports: [BurbujaMensaje] }).compileComponents();
    fixture = TestBed.createComponent(BurbujaMensaje);
    fixture.componentRef.setInput('mensaje', MENSAJE);
    fixture.componentRef.setInput('mia', true);
    fixture.detectChanges();
  });

  it('should create', () => {
    expect(fixture.componentInstance).toBeTruthy();
  });

  it('shows the text of the message', () => {
    expect(fixture.nativeElement.textContent).toContain('Hola Nerea!');
  });
});
