import { ComponentFixture, TestBed } from '@angular/core/testing';
import { SelectorFondo } from './selector-fondo';

describe('SelectorFondo', () => {
  let component: SelectorFondo;
  let fixture: ComponentFixture<SelectorFondo>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [SelectorFondo],
    }).compileComponents();

    fixture = TestBed.createComponent(SelectorFondo);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
