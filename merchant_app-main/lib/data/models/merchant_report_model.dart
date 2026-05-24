class MerchantReportModel {
  final ReportRange range;
  final ReportSummary summary;
  final List<DailyReportPoint> daily;
  final Map<String, int> byStatus;
  final List<TopProductReportItem> topProducts;

  const MerchantReportModel({
    required this.range,
    required this.summary,
    required this.daily,
    required this.byStatus,
    required this.topProducts,
  });

  factory MerchantReportModel.fromJson(Map<String, dynamic> json) {
    final rawStatuses = Map<String, dynamic>.from(json['by_status'] ?? {});

    return MerchantReportModel(
      range: ReportRange.fromJson(Map<String, dynamic>.from(json['range'] ?? {})),
      summary: ReportSummary.fromJson(Map<String, dynamic>.from(json['summary'] ?? {})),
      daily: (json['daily'] as List<dynamic>? ?? [])
          .map((item) => DailyReportPoint.fromJson(Map<String, dynamic>.from(item)))
          .toList(),
      byStatus: rawStatuses.map(
        (key, value) => MapEntry(key, int.tryParse(value.toString()) ?? 0),
      ),
      topProducts: (json['top_products'] as List<dynamic>? ?? [])
          .map((item) => TopProductReportItem.fromJson(Map<String, dynamic>.from(item)))
          .toList(),
    );
  }
}

class ReportRange {
  final String from;
  final String to;

  const ReportRange({required this.from, required this.to});

  factory ReportRange.fromJson(Map<String, dynamic> json) {
    return ReportRange(
      from: json['from']?.toString() ?? '',
      to: json['to']?.toString() ?? '',
    );
  }
}

class ReportSummary {
  final int totalOrders;
  final double totalRevenue;
  final double avgOrderValue;
  final int cancelled;
  final int delivered;
  final String currency;

  const ReportSummary({
    required this.totalOrders,
    required this.totalRevenue,
    required this.avgOrderValue,
    required this.cancelled,
    required this.delivered,
    required this.currency,
  });

  factory ReportSummary.fromJson(Map<String, dynamic> json) {
    return ReportSummary(
      totalOrders: int.tryParse(json['total_orders'].toString()) ?? 0,
      totalRevenue: double.tryParse(json['total_revenue'].toString()) ?? 0,
      avgOrderValue: double.tryParse(json['avg_order_value'].toString()) ?? 0,
      cancelled: int.tryParse(json['cancelled'].toString()) ?? 0,
      delivered: int.tryParse(json['delivered'].toString()) ?? 0,
      currency: json['currency']?.toString() ?? 'MAD',
    );
  }
}

class DailyReportPoint {
  final String day;
  final int orders;
  final double revenue;

  const DailyReportPoint({
    required this.day,
    required this.orders,
    required this.revenue,
  });

  factory DailyReportPoint.fromJson(Map<String, dynamic> json) {
    return DailyReportPoint(
      day: json['day']?.toString() ?? '',
      orders: int.tryParse(json['orders'].toString()) ?? 0,
      revenue: double.tryParse(json['revenue'].toString()) ?? 0,
    );
  }
}

class TopProductReportItem {
  final int? productId;
  final String productName;
  final int quantitySold;
  final double revenue;

  const TopProductReportItem({
    required this.productId,
    required this.productName,
    required this.quantitySold,
    required this.revenue,
  });

  factory TopProductReportItem.fromJson(Map<String, dynamic> json) {
    return TopProductReportItem(
      productId: int.tryParse(json['product_id'].toString()),
      productName: json['product_name']?.toString() ?? 'Unnamed product',
      quantitySold: int.tryParse(json['qty_sold'].toString()) ?? 0,
      revenue: double.tryParse(json['revenue'].toString()) ?? 0,
    );
  }
}
