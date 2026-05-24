class DashboardModel {
  final int ordersToday;
  final double revenueToday;
  final int newOrders;
  final int totalCustomers;
  final String currency;
  final List<dynamic> recentOrders; // We'll use a dynamic list for now or create an Order model later

  DashboardModel({
    required this.ordersToday,
    required this.revenueToday,
    required this.newOrders,
    required this.totalCustomers,
    required this.currency,
    required this.recentOrders,
  });

  factory DashboardModel.fromJson(Map<String, dynamic> json) {
    return DashboardModel(
      ordersToday: int.tryParse(json['orders_today'].toString()) ?? 0,
      revenueToday: double.tryParse(json['revenue_today'].toString()) ?? 0.0,
      newOrders: int.tryParse(json['new_orders'].toString()) ?? 0,
      totalCustomers: int.tryParse(json['total_customers'].toString()) ?? 0,
      currency: json['currency'] ?? 'MAD',
      recentOrders: (json['recent_orders'] is Map) 
          ? (json['recent_orders']['data'] ?? []) 
          : (json['recent_orders'] ?? []),
    );
  }
}
