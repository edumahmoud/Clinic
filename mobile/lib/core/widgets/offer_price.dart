import 'package:flutter/material.dart';

import '../format.dart';
import '../theme/app_theme.dart';
import '../../features/marketplace/models/marketplace.dart';

/// A price with an offer on it, drawn as an offer.
///
/// The published price stays visible and struck, the price the patient pays
/// carries the weight, and «عرض» names what is happening. One widget so the
/// clinic page and the doctor list cannot drift into two different ways of
/// saying the same thing.
class OfferPrice extends StatelessWidget {
  const OfferPrice({
    required this.priceMinor,
    required this.currency,
    required this.priceKnown,
    required this.locale,
    this.offer,
    this.freeLabel = 'مجانًا',
    this.laterLabel = 'يُحدد لاحقاً',
    this.fontSize = 14,
    this.weight = FontWeight.w700,
    super.key,
  });

  final int priceMinor;
  final String currency;
  final bool priceKnown;
  final String locale;
  final PriceOffer? offer;
  final String freeLabel;
  final String laterLabel;
  final double fontSize;

  /// The weight the screen used for this price before it could carry an offer, so a row
  /// with no offer draws exactly as it did.
  final FontWeight weight;

  @override
  Widget build(BuildContext context) {
    if (!priceKnown) {
      return Text(
        laterLabel,
        style: TextStyle(
          fontSize: fontSize,
          fontWeight: weight,
          color: AppColors.primary,
        ),
      );
    }

    final PriceOffer? live = offer;

    if (live == null) {
      return Text(
        priceMinor == 0
            ? freeLabel
            : formatMoney(priceMinor, currency, locale),
        style: TextStyle(
          fontSize: fontSize,
          fontWeight: weight,
          color: AppColors.primary,
        ),
      );
    }

    // The reading order is the order of the children: in Arabic the row lays out
    // right to left, so «عرض» comes first and reads rightmost, then what the
    // patient pays, and the price he no longer pays last - struck, on the left.
    return Row(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.baseline,
      textBaseline: TextBaseline.alphabetic,
      children: <Widget>[
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
          decoration: BoxDecoration(
            border: Border.all(color: AppColors.primary, width: 1),
            borderRadius: BorderRadius.circular(4),
          ),
          child: Text(
            'عرض',
            style: TextStyle(
              fontSize: fontSize - 4,
              fontWeight: FontWeight.w600,
              color: AppColors.primary,
            ),
          ),
        ),
        const SizedBox(width: 6),
        Text(
          formatMoney(live.finalMinor, currency, locale),
          style: TextStyle(
            fontSize: fontSize,
            fontWeight: weight,
            color: AppColors.primary,
          ),
        ),
        const SizedBox(width: 6),
        Text(
          formatMoney(priceMinor, currency, locale),
          style: TextStyle(
            fontSize: fontSize - 2,
            color: AppColors.muted,
            decoration: TextDecoration.lineThrough,
          ),
        ),
      ],
    );
  }
}
