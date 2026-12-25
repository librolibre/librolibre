import { ComponentFixture, TestBed } from '@angular/core/testing';
import { CabeceraChat } from './cabecera-chat';

describe('CabeceraChat', () => {
  let component: CabeceraChat;
  let fixture: ComponentFixture<CabeceraChat>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [CabeceraChat],
    }).compileComponents();

    fixture = TestBed.createComponent(CabeceraChat);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
