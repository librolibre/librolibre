import { ComponentFixture, TestBed } from '@angular/core/testing';
import { SelectorFotos } from './selector-fotos';

describe('SelectorFotos', () => {
  let component: SelectorFotos;
  let fixture: ComponentFixture<SelectorFotos>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [SelectorFotos],
    }).compileComponents();

    fixture = TestBed.createComponent(SelectorFotos);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
