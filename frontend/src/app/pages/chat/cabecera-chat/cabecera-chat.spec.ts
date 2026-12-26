import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Offer } from '../../../core/models';
import { CabeceraChat } from './cabecera-chat';

const SOLICITUD = {
  id: 27,
  type: 'donation',
  status: 'pending',
  requester: { id: 3, username: 'Alejandro', photo_url: null },
  owner: { id: 10, username: 'Nerea', photo_url: null },
  requested_book: { id: 23, title: 'Matilda', cover_url: null, photos: [] },
  offered_book: null,
  chat_read_only: false,
  unread_messages: 0,
  created_at: '2026-12-25T20:52:00Z',
} as unknown as Offer;

describe('CabeceraChat', () => {
  let fixture: ComponentFixture<CabeceraChat>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({ imports: [CabeceraChat] }).compileComponents();
    fixture = TestBed.createComponent(CabeceraChat);
    fixture.componentRef.setInput('solicitud', SOLICITUD);
    fixture.componentRef.setInput('miId', 3);
    fixture.detectChanges();
  });

  it('should create', () => {
    expect(fixture.componentInstance).toBeTruthy();
  });

  it('shows the other person, not me', () => {
    expect(fixture.nativeElement.textContent).toContain('Nerea');
  });
});
