import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ModalDenuncia } from './modal-denuncia';

describe('ModalDenuncia', () => {
  let fixture: ComponentFixture<ModalDenuncia>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [ModalDenuncia],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    fixture = TestBed.createComponent(ModalDenuncia);
    fixture.componentRef.setInput('usuario', { id: 10, username: 'Nerea', photo_url: null });
    fixture.detectChanges();
  });

  it('should create', () => {
    expect(fixture.componentInstance).toBeTruthy();
  });
});
