import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ChatDenuncia } from './chat-denuncia';

describe('ChatDenuncia', () => {
  let component: ChatDenuncia;
  let fixture: ComponentFixture<ChatDenuncia>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [ChatDenuncia],
    }).compileComponents();

    fixture = TestBed.createComponent(ChatDenuncia);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
