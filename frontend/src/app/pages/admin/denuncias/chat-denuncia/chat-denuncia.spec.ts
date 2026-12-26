import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ChatDenuncia } from './chat-denuncia';

describe('ChatDenuncia', () => {
  let fixture: ComponentFixture<ChatDenuncia>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [ChatDenuncia],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    fixture = TestBed.createComponent(ChatDenuncia);
    fixture.componentRef.setInput('offerId', 27);
    fixture.componentRef.setInput('denunciante', { id: 3, username: 'Alejandro', photo_url: null });
    fixture.componentRef.setInput('denunciado', { id: 10, username: 'Nerea', photo_url: null });
    fixture.detectChanges();
  });

  it('should create', () => {
    expect(fixture.componentInstance).toBeTruthy();
  });
});
