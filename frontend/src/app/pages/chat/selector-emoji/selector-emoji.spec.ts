import { ComponentFixture, TestBed } from '@angular/core/testing';
import { SelectorEmoji } from './selector-emoji';

describe('SelectorEmoji', () => {
  let component: SelectorEmoji;
  let fixture: ComponentFixture<SelectorEmoji>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [SelectorEmoji],
    }).compileComponents();

    fixture = TestBed.createComponent(SelectorEmoji);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
