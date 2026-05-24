import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../../data/models/merchant_report_model.dart';
import '../../../domain/providers/auth_provider.dart';
import '../../../domain/providers/dashboard_provider.dart';
import '../analytics/analytics_screen.dart';
import '../orders/order_list_screen.dart';
import '../products/product_list_screen.dart';
import '../../widgets/modern_ui.dart';

class DashboardScreen extends StatelessWidget {
  const DashboardScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final dashboardProvider = context.watch<DashboardProvider>();
    final user = auth.user;
    final stats = dashboardProvider.data;
    final report = dashboardProvider.report;
    final currency = report?.summary.currency ?? stats?.currency ?? 'MAD';

    return Scaffold(
      backgroundColor: AppPalette.background,
      body: PageBackdrop(
        child: SafeArea(
          child: RefreshIndicator(
            onRefresh: dashboardProvider.refreshAll,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 120),
              children: [
                AnimatedReveal(
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'WELCOME BACK',
                              style: TextStyle(
                                color: AppPalette.textSecondary.withValues(
                                  alpha: 0.8,
                                ),
                                fontSize: 11,
                                fontWeight: FontWeight.w800,
                                letterSpacing: 0.6,
                              ),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              user?.name ?? 'Merchant',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontSize: 30,
                                fontWeight: FontWeight.w900,
                                color: AppPalette.textPrimary,
                              ),
                            ),
                          ],
                        ),
                      ),
                      _MerchantAvatar(
                        imageUrl: user?.avatar,
                        initial: _initialFor(user?.name),
                        radius: 25,
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 70),
                  child: SegmentedSelector<int>(
                    selected: dashboardProvider.selectedRangeDays,
                    options: const [
                      (7, 'Today'),
                      (30, 'Weekly'),
                      (90, 'Monthly'),
                    ],
                    onChanged: (value) =>
                        dashboardProvider.fetchReport(days: value),
                  ),
                ),
                const SizedBox(height: 16),
                if (dashboardProvider.errorMessage != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: PremiumCard(
                      color: AppPalette.dangerSoft,
                      child: Row(
                        children: [
                          const Icon(
                            Icons.error_outline,
                            color: AppPalette.danger,
                          ),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(dashboardProvider.errorMessage!),
                          ),
                        ],
                      ),
                    ),
                  ),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 120),
                  child: GridView.count(
                    crossAxisCount: 2,
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    crossAxisSpacing: 12,
                    mainAxisSpacing: 12,
                    childAspectRatio: 0.98,
                    children: [
                      MetricCard(
                        title: 'Orders Today',
                        value: '${stats?.ordersToday ?? 0}',
                        subtitle: 'Live workload',
                        icon: Icons.pending_actions_outlined,
                        tint: AppPalette.primarySoft,
                        accent: AppPalette.primary,
                        progress: _progress(
                          stats?.ordersToday.toDouble() ?? 0,
                          100,
                        ),
                        onTap: () => Navigator.push(
                          context,
                          MaterialPageRoute(
                            builder: (_) => const OrderListScreen(),
                          ),
                        ),
                      ),
                      MetricCard(
                        title: 'Total Orders',
                        value: '${report?.summary.totalOrders ?? 0}',
                        subtitle: 'Current period',
                        icon: Icons.receipt_long_outlined,
                        tint: AppPalette.surface,
                        accent: AppPalette.textPrimary,
                        progress: _progress(
                          (report?.summary.delivered ?? 0).toDouble(),
                          (report?.summary.totalOrders ?? 1).toDouble(),
                        ),
                        onTap: () => Navigator.push(
                          context,
                          MaterialPageRoute(
                            builder: (_) => const OrderListScreen(),
                          ),
                        ),
                      ),
                      MetricCard(
                        title: 'Clients',
                        value: '${stats?.totalCustomers ?? 0}',
                        subtitle: 'Active audience',
                        icon: Icons.people_outline,
                        tint: AppPalette.infoSoft,
                        accent: AppPalette.info,
                        progress: _progress(
                          (stats?.totalCustomers ?? 0).toDouble(),
                          500,
                        ),
                      ),
                      MetricCard(
                        title: 'Revenue',
                        value: (report?.summary.totalRevenue ?? 0)
                            .toStringAsFixed(0),
                        subtitle: currency,
                        icon: Icons.attach_money_rounded,
                        tint: AppPalette.pinkSoft,
                        accent: AppPalette.rose,
                        progress: _progress(
                          report?.summary.totalRevenue ?? 0,
                          10000,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                const SectionHeader(
                  title: 'Quick Actions',
                  subtitle: 'Jump into your main workflows',
                ),
                const SizedBox(height: 10),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 170),
                  child: QuickActionCard(
                    title: 'Manage Products',
                    subtitle: 'Add, edit, and organize your catalog',
                    icon: Icons.inventory_2_outlined,
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(
                        builder: (_) => const ProductListScreen(),
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 10),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 220),
                  child: QuickActionCard(
                    title: 'Process Orders',
                    subtitle: 'Review queue and update statuses',
                    icon: Icons.receipt_long_outlined,
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(
                        builder: (_) => const OrderListScreen(),
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 10),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 270),
                  child: QuickActionCard(
                    title: 'View Analytics',
                    subtitle: 'Open charts and top-performing items',
                    icon: Icons.insights_outlined,
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(
                        builder: (_) => const AnalyticsScreen(),
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 320),
                  child: PremiumCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const SectionHeader(
                          title: 'Revenue',
                          subtitle: 'Smooth performance overview',
                        ),
                        const SizedBox(height: 16),
                        SizedBox(
                          height: 220,
                          child: _DashboardLineChart(
                            points: report?.daily ?? const [],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 370),
                  child: PremiumCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const SectionHeader(
                          title: 'Recent Orders',
                          subtitle: 'Latest customer activity',
                        ),
                        const SizedBox(height: 8),
                        if (stats?.recentOrders.isEmpty ?? true)
                          const Padding(
                            padding: EdgeInsets.symmetric(vertical: 14),
                            child: Text('No recent orders yet.'),
                          )
                        else
                          ...stats!.recentOrders
                              .take(4)
                              .map(
                                (order) => _RecentOrderRow(
                                  order: order,
                                  currency: currency,
                                ),
                              ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _DashboardLineChart extends StatelessWidget {
  final List<DailyReportPoint> points;

  const _DashboardLineChart({required this.points});

  @override
  Widget build(BuildContext context) {
    final data = points.isEmpty
        ? [const DailyReportPoint(day: 'N/A', orders: 0, revenue: 0)]
        : points.take(7).toList();

    final revenueSpots = <FlSpot>[];
    final orderSpots = <FlSpot>[];

    for (var i = 0; i < data.length; i++) {
      revenueSpots.add(FlSpot(i.toDouble(), data[i].revenue));
      orderSpots.add(FlSpot(i.toDouble(), data[i].orders.toDouble()));
    }

    final maxRevenue = data
        .map((e) => e.revenue)
        .fold<double>(0, (a, b) => a > b ? a : b);
    final maxOrders = data
        .map((e) => e.orders.toDouble())
        .fold<double>(0, (a, b) => a > b ? a : b);
    final maxY = [maxRevenue, maxOrders].reduce((a, b) => a > b ? a : b);

    return LineChart(
      LineChartData(
        minY: 0,
        maxY: maxY <= 0 ? 10 : maxY * 1.25,
        borderData: FlBorderData(show: false),
        gridData: FlGridData(
          show: true,
          drawVerticalLine: false,
          getDrawingHorizontalLine: (value) => FlLine(color: AppPalette.border),
        ),
        titlesData: FlTitlesData(
          topTitles: const AxisTitles(
            sideTitles: SideTitles(showTitles: false),
          ),
          rightTitles: const AxisTitles(
            sideTitles: SideTitles(showTitles: false),
          ),
          leftTitles: AxisTitles(
            sideTitles: SideTitles(
              showTitles: true,
              reservedSize: 30,
              getTitlesWidget: (value, meta) => Text(
                value.toInt().toString(),
                style: const TextStyle(
                  fontSize: 10,
                  color: AppPalette.textSecondary,
                ),
              ),
            ),
          ),
          bottomTitles: AxisTitles(
            sideTitles: SideTitles(
              showTitles: true,
              getTitlesWidget: (value, meta) {
                final index = value.toInt();
                if (index < 0 || index >= data.length) {
                  return const SizedBox.shrink();
                }
                final raw = data[index].day;
                final label = raw.length >= 10 ? raw.substring(5) : raw;
                return Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: Text(
                    label,
                    style: const TextStyle(
                      fontSize: 10,
                      color: AppPalette.textSecondary,
                    ),
                  ),
                );
              },
            ),
          ),
        ),
        lineBarsData: [
          LineChartBarData(
            spots: revenueSpots,
            isCurved: true,
            color: AppPalette.textPrimary,
            barWidth: 3,
            dotData: const FlDotData(show: false),
            belowBarData: BarAreaData(
              show: true,
              color: AppPalette.textPrimary.withValues(alpha: 0.08),
            ),
          ),
          LineChartBarData(
            spots: orderSpots,
            isCurved: true,
            color: AppPalette.primary,
            barWidth: 3,
            dotData: const FlDotData(show: false),
            belowBarData: BarAreaData(
              show: true,
              color: AppPalette.primary.withValues(alpha: 0.12),
            ),
          ),
        ],
      ),
    );
  }
}

class _RecentOrderRow extends StatelessWidget {
  final Map<String, dynamic> order;
  final String currency;

  const _RecentOrderRow({required this.order, required this.currency});

  @override
  Widget build(BuildContext context) {
    final name = order['customer_name']?.toString() ?? 'Guest';
    final total = order['total_price']?.toString() ?? '0';
    final status = order['status']?.toString() ?? 'new';

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Row(
        children: [
          CircleAvatar(
            radius: 20,
            backgroundColor: AppPalette.primarySoft,
            child: Text(
              name.isEmpty ? 'G' : name[0].toUpperCase(),
              style: const TextStyle(
                color: AppPalette.primary,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(name, style: const TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 2),
                Text(
                  status.toUpperCase(),
                  style: const TextStyle(
                    fontSize: 12,
                    color: AppPalette.textSecondary,
                  ),
                ),
              ],
            ),
          ),
          AppPill(
            label: '$total $currency',
            background: AppPalette.primarySoft,
            foreground: AppPalette.primary,
          ),
        ],
      ),
    );
  }
}

double _progress(double value, double total) {
  if (total <= 0) {
    return 0;
  }
  return (value / total).clamp(0, 1);
}

String _initialFor(String? name) {
  if (name == null || name.trim().isEmpty) {
    return 'M';
  }
  return name.trim()[0].toUpperCase();
}

class _MerchantAvatar extends StatelessWidget {
  final String? imageUrl;
  final String initial;
  final double radius;

  const _MerchantAvatar({
    required this.imageUrl,
    required this.initial,
    required this.radius,
  });

  @override
  Widget build(BuildContext context) {
    final hasImage = imageUrl?.isNotEmpty ?? false;

    return ClipOval(
      child: Container(
        width: radius * 2,
        height: radius * 2,
        color: AppPalette.surface,
        alignment: Alignment.center,
        child: hasImage
            ? Image.network(
                imageUrl!,
                width: radius * 2,
                height: radius * 2,
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => _AvatarInitial(initial: initial),
              )
            : _AvatarInitial(initial: initial),
      ),
    );
  }
}

class _AvatarInitial extends StatelessWidget {
  final String initial;

  const _AvatarInitial({required this.initial});

  @override
  Widget build(BuildContext context) {
    return Text(
      initial,
      style: const TextStyle(
        fontWeight: FontWeight.w800,
        color: AppPalette.primary,
      ),
    );
  }
}
