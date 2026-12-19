import 'package:flutter/material.dart';

/// A tooth, drawn rather than shipped: a wide crown with two roots.
///
/// It marks the home tab of the patient's bar. Drawn from a path so it stays
/// sharp at every density and costs no asset and no package.
class ToothIcon extends StatelessWidget {
  const ToothIcon({this.size = 24, this.color = Colors.white, super.key});

  final double size;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: size,
      height: size,
      child: CustomPaint(painter: _ToothPainter(color: color)),
    );
  }
}

class _ToothPainter extends CustomPainter {
  const _ToothPainter({required this.color});

  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    // The path is drawn on a 24-unit square and scaled to whatever size the
    // bar asks for.
    final scale = size.shortestSide / 24.0;
    final path = Path()
      ..moveTo(4.2, 6.4)
      ..cubicTo(4.6, 4.2, 7.0, 3.2, 12, 3.2)
      ..cubicTo(17, 3.2, 19.4, 4.2, 19.8, 6.4)
      ..cubicTo(20.2, 8.6, 19.2, 10.2, 18.6, 12.4)
      ..cubicTo(18.0, 14.6, 18.2, 17.4, 17.2, 19.6)
      ..cubicTo(16.6, 21.0, 15.0, 21.0, 14.6, 19.4)
      ..cubicTo(14.2, 17.6, 14.4, 15.4, 13.6, 14.6)
      ..cubicTo(13.0, 14.0, 11.0, 14.0, 10.4, 14.6)
      ..cubicTo(9.6, 15.4, 9.8, 17.6, 9.4, 19.4)
      ..cubicTo(9.0, 21.0, 7.4, 21.0, 6.8, 19.6)
      ..cubicTo(5.8, 17.4, 6.0, 14.6, 5.4, 12.4)
      ..cubicTo(4.8, 10.2, 3.8, 8.6, 4.2, 6.4)
      ..close();

    canvas.save();
    canvas.scale(scale, scale);
    canvas.drawPath(path, Paint()..color = color);
    canvas.restore();
  }

  @override
  bool shouldRepaint(covariant _ToothPainter oldDelegate) =>
      oldDelegate.color != color;
}
