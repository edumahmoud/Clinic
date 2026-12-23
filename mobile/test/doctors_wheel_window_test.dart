import 'package:clinicflow/features/home/ui/center_home.dart';
import 'package:flutter_test/flutter_test.dart';

/// The doctors row builds only the cards the viewport can reach. These are the
/// edges: no doctors, one, two, and more than a screenful - the window must
/// never run past the ends, never wrap, and never grow with the count.
void main() {
  test('no doctors: there is nothing to build', () {
    expect(
      doctorsWheelWindow(offset: 0, viewportWidth: 390, count: 0),
      (0, -1),
    );
  });

  test('one doctor: one card, and no neighbour on either side', () {
    expect(
      doctorsWheelWindow(offset: 0, viewportWidth: 390, count: 1),
      (0, 0),
    );
    expect(
      doctorsWheelWindow(offset: 480, viewportWidth: 390, count: 1),
      (0, 0),
    );
  });

  test('two doctors: both, inside the list', () {
    final (int first, int last) =
        doctorsWheelWindow(offset: 0, viewportWidth: 390, count: 2);
    expect(first, 0);
    expect(last, 1);
  });

  test('forty doctors: a handful built at the start', () {
    final (int first, int last) =
        doctorsWheelWindow(offset: 0, viewportWidth: 390, count: 40);
    expect(first, 0);
    expect(last - first + 1, lessThanOrEqualTo(6));
  });

  test('forty doctors: a handful built in the middle', () {
    final (int first, int last) =
        doctorsWheelWindow(offset: 2000, viewportWidth: 390, count: 40);
    expect(first, greaterThan(0));
    expect(last, lessThan(39));
    expect(last - first + 1, lessThanOrEqualTo(6));
  });

  test('forty doctors: the end stops at the last card', () {
    const double step = 172 + 40;
    final (int first, int last) = doctorsWheelWindow(
      offset: 39 * step,
      viewportWidth: 390,
      count: 40,
    );
    expect(first, greaterThanOrEqualTo(0));
    expect(last, 39);
    expect(last - first + 1, lessThanOrEqualTo(6));
  });
}
