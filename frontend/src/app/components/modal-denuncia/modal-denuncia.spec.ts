import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ModalDenuncia } from './modal-denuncia';

describe('ModalDenuncia', () => {
  let component: ModalDenuncia;
  let fixture: ComponentFixture<ModalDenuncia>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [ModalDenuncia],
    }).compileComponents();

    fixture = TestBed.createComponent(ModalDenuncia);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
