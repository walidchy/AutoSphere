import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../../data/models/merchant_report_model.dart';
import '../../../domain/providers/dashboard_provider.dart';
import '../../widgets/modern_ui.dart';

class AnalyticsScreen extends StatelessWidget {
  const AnalyticsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final dashboard = context.watch<DashboardProvider>();
    final report = dashboard.report;
    final currency = report?.summary.currency ?? 'MAD';

    return Scaffold(
      backgroundColor: AppPalette.background,
      body: PageBackdrop(
        child: SafeArea(
          child: RefreshIndicator(
            onRefresh: dashboard.refreshAll,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 10, 16, 120),
              children: [
                const AnimatedReveal(
                  child: SectionHeader(
                    title: 'Analytics',
                    subtitle: 'Track sales trends and business health.',
                  ),
                ),
                const SizedBox(height: 16),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 70),
                  child: SegmentedSelector<int>(
                    selected: dashboard.selectedRangeDays,
                    options: const [
                      (7, 'Today'),
                      (30, 'Weekly'),
                      (90, 'Monthly'),
                    ],
                    onChanged: (days) => dashboard.fetchReport(days: days),
                  ),
                ),
                const SizedBox(height: 16),
                if (dashboard.isReportLoading && report == null)
                  const Center(
                    child: Padding(
                      padding: EdgeInsets.symmetric(vertical: 40),
                      child: CircularProgressIndicator(),
                    ),
                  )
                else if (report == null)
                  const EmptyStateCard(
                    icon: Icons.insights_outlined,
                    title: 'No analytics available',
                    subtitle: 'Pull to refresh and try again.',
                  )
                else ...[
                  AnimatedReveal(
                    delay: const Duration(milliseconds: 120),
                    child: Row(
                      children: [
                        Expanded(
                          child: MetricCard(
                            title: 'Total Sales',
                            value: _compactMoney(report.summary.totalRevenue),
                            subtitle: currency,
                            icon: Icons.bar_chart_outlined,
                            tint: AppPalette.primarySoft,
                            accent: AppPalette.primary,
                            progress: _progress(
                              report.summary.totalRevenue,
                              report.summary.totalRevenue + 1000,
                            ),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: MetricCard(
                            title: 'Average Sales',
                            value: _compactMoney(report.summary.avgOrderValue),
                            subtitle: 'Per order',
                            icon: Icons.show_chart_rounded,
                            tint: AppPalette.infoSoft,
                            accent: AppPalette.info,
                            progress: _progress(
                              report.summary.avgOrderValue,
                              500,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 16),
                  AnimatedReveal(
                    delay: const Duration(milliseconds: 180),
                    child: PremiumCard(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const SectionHeader(
                            title: 'Chart Orders',
                            subtitle: 'Smooth revenue trend',
                          ),
                          const SizedBox(height: 18),
                          SizedBox(
                            height: 220,
                            child: _RevenueLineChart(points: report.daily),
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  AnimatedReveal(
                    delay: const Duration(milliseconds: 240),
                    child: PremiumCard(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const SectionHeader(
                            title: 'Orders by Status',
                            subtitle: 'Distribution overview',
                          ),
                          const SizedBox(height: 18),
                          SizedBox(
                            height: 200,
                            child: _StatusBarChart(byStatus: report.byStatus),
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  AnimatedReveal(
                    delay: const Duration(milliseconds: 300),
                    child: PremiumCard(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const SectionHeader(
                            title: 'Trending Items',
                            subtitle: 'Best sellers in current period',
                          ),
                          const SizedBox(height: 8),
                          if (report.topProducts.isEmpty)
                            const Padding(
                              padding: EdgeInsets.symmetric(vertical: 18),
                              child: Text('No trending products yet.'),
                            )
                          else
                            ...report.topProducts
                                .take(5)
                                .map(
                                  (item) => _TrendingProductTile(
                                    item: item,
                                    currency: currency,
                                  ),
                                ),
                        ],
                      ),
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _RevenueLineChart extends StatelessWidget {
  final List<DailyReportPoint> points;

  const _RevenueLineChart({required this.points});

  @override
  Widget build(BuildContext context) {
    final data = points.isEmpty
        ? [const DailyReportPoint(day: 'N/A', orders: 0, revenue: 0)]
        : points;

    final spots = <FlSpot>[];
    for (var i = 0; i < data.length; i++) {
      spots.add(FlSpot(i.toDouble(), data[i].revenue));
    }

    final maxY = data
        .map((e) => e.revenue)
        .fold<double>(0, (a, b) => a > b ? a : b);
    final chartMaxY = maxY <= 0 ? 10 : maxY * 1.2;

    return LineChart(
      LineChartData(
        minY: 0,
        maxY: chartMaxY.toDouble(),
        gridData: FlGridData(
          show: true,
          drawVerticalLine: false,
          horizontalInterval: chartMaxY / 4,
          getDrawingHorizontalLine: (value) =>
              FlLine(color: AppPalette.border, strokeWidth: 1),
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
              reservedSize: 34,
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
                final label = data[index].day.length >= 10
                    ? data[index].day.substring(5)
                    : data[index].day;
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
        borderData: FlBorderData(show: false),
        lineTouchData: const LineTouchData(enabled: true),
        lineBarsData: [
          LineChartBarData(
            spots: spots,
            isCurved: true,
            color: AppPalette.textPrimary,
            barWidth: 3,
            belowBarData: BarAreaData(
              show: true,
              gradient: LinearGradient(
                colors: [
                  AppPalette.primary.withValues(alpha: 0.28),
                  AppPalette.primarySoft.withValues(alpha: 0.10),
                ],
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
              ),
            ),
            dotData: FlDotData(
              show: true,
              getDotPainter: (spot, barData, index, lineIndex) =>
                  FlDotCirclePainter(
                    radius: 3.5,
                    color: AppPalette.primary,
                    strokeWidth: 1,
                    strokeColor: Colors.white,
                  ),
            ),
          ),
        ],
      ),
    );
  }
}

class _StatusBarChart extends StatelessWidget {
  final Map<String, int> byStatus;

  const _StatusBarChart({required this.byStatus});

  @override
  Widget build(BuildContext context) {
    final entries = byStatus.entries.toList();
    if (entries.isEmpty) {
      return const Center(child: Text('No status data available.'));
    }

    final maxY = entries
        .map((e) => e.value.toDouble())
        .fold<double>(0, (a, b) => a > b ? a : b);

    return BarChart(
      BarChartData(
        maxY: maxY <= 0 ? 5 : maxY * 1.4,
        gridData: FlGridData(
          show: true,
          drawVerticalLine: false,
          getDrawingHorizontalLine: (value) => FlLine(color: AppPalette.border),
        ),
        borderData: FlBorderData(show: false),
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
                if (index < 0 || index >= entries.length) {
                  return const SizedBox.shrink();
                }
                return Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: Text(
                    entries[index].key.length > 3
                        ? entries[index].key.substring(0, 3).toUpperCase()
                        : entries[index].key.toUpperCase(),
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
        barGroups: [
          for (var i = 0; i < entries.length; i++)
            BarChartGroupData(
              x: i,
              barRods: [
                BarChartRodData(
                  toY: entries[i].value.toDouble(),
                  width: 18,
                  borderRadius: BorderRadius.circular(6),
                  gradient: const LinearGradient(
                    colors: [AppPalette.textPrimary, AppPalette.primary],
                    begin: Alignment.bottomCenter,
                    end: Alignment.topCenter,
                  ),
                ),
              ],
            ),
        ],
      ),
    );
  }
}

class _TrendingProductTile extends StatelessWidget {
  final TopProductReportItem item;
  final String currency;

  const _TrendingProductTile({required this.item, required this.currency});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Row(
        children: [
          Container(
            width: 52,
            height: 52,
            decoration: BoxDecoration(
              color: AppPalette.primarySoft,
              borderRadius: BorderRadius.circular(14),
            ),
            alignment: Alignment.center,
            child: Text(
              item.productName.isEmpty
                  ? '?'
                  : item.productName[0].toUpperCase(),
              style: const TextStyle(
                fontWeight: FontWeight.w800,
                color: AppPalette.primary,
              ),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  item.productName,
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 2),
                Text(
                  '${item.quantitySold} sold',
                  style: const TextStyle(
                    color: AppPalette.textSecondary,
                    fontSize: 12,
                  ),
                ),
              ],
            ),
          ),
          Text(
            '${item.revenue.toStringAsFixed(2)} $currency',
            style: const TextStyle(fontWeight: FontWeight.w800),
          ),
        ],
      ),
    );
  }
}

String _compactMoney(double value) {
  if (value >= 1000000) {
    return '${(value / 1000000).toStringAsFixed(1)}M';
  }
  if (value >= 1000) {
    return '${(value / 1000).toStringAsFixed(1)}K';
  }
  return value.toStringAsFixed(0);
}

double _progress(double value, double total) {
  if (total <= 0) {
    return 0;
  }
  return (value / total).clamp(0, 1);
}
