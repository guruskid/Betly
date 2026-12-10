import 'package:flutter/widgets.dart';

/// Small, dependency-free formatting helpers so the UI can stay precise
/// without pulling a locale package into the bundle.
class Fmt {
  Fmt._();

  static const _weekdays = <String>[
    'Mon',
    'Tue',
    'Wed',
    'Thu',
    'Fri',
    'Sat',
    'Sun',
  ];

  static const _weekdaysFull = <String>[
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
  ];

  static const _monthsFull = <String>[
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
  ];

  static const _months = <String>[
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
  ];

  static String weekday(DateTime value) => _weekdays[value.weekday - 1];

  static String month(DateTime value) => _months[value.month - 1];

  static String clock(DateTime value) {
    final hour = value.hour.toString().padLeft(2, '0');
    final minute = value.minute.toString().padLeft(2, '0');
    return '$hour:$minute';
  }

  static String shortDate(DateTime value) =>
      '${weekday(value)} ${value.day} ${month(value)}';

  static String longDate(DateTime value) =>
      '${weekday(value)}, ${value.day} ${month(value)} ${value.year}';

  static String fullDate(DateTime value) =>
      '${_weekdaysFull[value.weekday - 1]}, ${value.day} '
      '${_monthsFull[value.month - 1]}';

  static String relativeToNow(DateTime value) {
    final now = DateTime.now();
    final difference = value.difference(now);
    if (difference.isNegative) {
      return 'Started';
    }
    if (difference.inMinutes < 60) {
      return 'In ${difference.inMinutes.clamp(1, 59)} min';
    }
    if (difference.inHours < 24) {
      final hours = difference.inHours;
      final minutes = difference.inMinutes % 60;
      return minutes == 0 ? 'In ${hours}h' : 'In ${hours}h ${minutes}m';
    }
    if (difference.inDays == 1) {
      return 'Tomorrow';
    }
    return 'In ${difference.inDays} days';
  }

  static String timeAgo(DateTime value) {
    final difference = DateTime.now().difference(value);
    if (difference.inMinutes < 1) {
      return 'Just now';
    }
    if (difference.inMinutes < 60) {
      return '${difference.inMinutes}m ago';
    }
    if (difference.inHours < 24) {
      return '${difference.inHours}h ago';
    }
    if (difference.inDays == 1) {
      return 'Yesterday';
    }
    if (difference.inDays < 7) {
      return '${difference.inDays}d ago';
    }
    return shortDate(value);
  }

  static String percent(double value, {int decimals = 0}) =>
      '${value.toStringAsFixed(decimals)}%';

  static String amount(double value) {
    final rounded = value.round();
    final digits = rounded.toString();
    final buffer = StringBuffer();
    for (var index = 0; index < digits.length; index++) {
      if (index > 0 && (digits.length - index) % 3 == 0) {
        buffer.write(',');
      }
      buffer.write(digits[index]);
    }
    return buffer.toString();
  }

  static String money(double value) => 'NGN ${amount(value)}';

  static String count(int value) {
    final digits = value.toString();
    final buffer = StringBuffer();
    for (var index = 0; index < digits.length; index++) {
      if (index > 0 && (digits.length - index) % 3 == 0) {
        buffer.write(',');
      }
      buffer.write(digits[index]);
    }
    return buffer.toString();
  }

  static String initials(String name) {
    final parts = name
        .trim()
        .split(RegExp(r'\s+'))
        .where((part) => part.isNotEmpty);
    if (parts.isEmpty) {
      return '?';
    }
    if (parts.length == 1) {
      return parts.first
          .substring(0, parts.first.length.clamp(1, 2))
          .toUpperCase();
    }
    return (parts.first[0] + parts.elementAt(1)[0]).toUpperCase();
  }
}

/// Maps a full club name to the crest asset slug used by the website
/// (`Paris Saint-Germain` → `paris-saint-germain`).
String clubSlug(String name) {
  const aliases = <String, String>{
    'man city': 'manchester-city',
    'man united': 'manchester-united',
    'newcastle': 'newcastle-united',
    'tottenham': 'tottenham-hotspur',
    'paris sg': 'paris-saint-germain',
    'psg': 'paris-saint-germain',
    'dortmund': 'borussia-dortmund',
    'inter': 'inter-milan',
    'bayern munich': 'bayern-munich',
    'shooting stars': 'shooting-stars',
    'rangers international': 'rangers-international',
  };
  final key = name.trim().toLowerCase();
  final alias = aliases[key];
  if (alias != null) {
    return alias;
  }

  return key
      .replaceAll('&', 'and')
      .replaceAll(RegExp(r'[^a-z0-9]+'), '-')
      .replaceAll(RegExp(r'^-+|-+$'), '');
}

/// Deterministic pastel derived from a name, used for crest placeholders.
Color seedColor(String name) {
  const palette = <Color>[
    Color(0xFF1B6B45),
    Color(0xFF3E7082),
    Color(0xFF8A5A2B),
    Color(0xFF6C4E7A),
    Color(0xFF9B4A4A),
    Color(0xFF3F5F8A),
    Color(0xFF6B6B35),
    Color(0xFF2F6F6B),
  ];
  var hash = 0;
  for (final unit in name.codeUnits) {
    hash = (hash * 31 + unit) & 0x7fffffff;
  }
  return palette[hash % palette.length];
}
