import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../../../data/models/order_model.dart';
import '../../../domain/providers/order_provider.dart';
import '../../widgets/modern_ui.dart';
import 'order_detail_screen.dart';

class OrderListScreen extends StatefulWidget {
  const OrderListScreen({super.key});

  @override
  State<OrderListScreen> createState() => _OrderListScreenState();
}

class _OrderListScreenState extends State<OrderListScreen> {
  final List<(String, String)> _tabs = const [
    ('all', 'All'),
    ('new', 'New'),
    ('processing', 'Preparing'),
    ('completed', 'Done'),
    ('cancelled', 'Cancelled'),
  ];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<OrderProvider>().fetchOrders(status: 'all', page: 1);
    });
  }

  Future<void> _pickDate() async {
    final provider = context.read<OrderProvider>();
    final picked = await showDatePicker(
      context: context,
      initialDate: provider.selectedDate ?? DateTime.now(),
      firstDate: DateTime.now().subtract(const Duration(days: 365)),
      lastDate: DateTime.now().add(const Duration(days: 365)),
    );

    if (picked != null) {
      await provider.setDate(picked);
    }
  }

  @override
  Widget build(BuildContext context) {
    final orders = context.watch<OrderProvider>();

    return Scaffold(
      backgroundColor: AppPalette.background,
      body: PageBackdrop(
        child: SafeArea(
          child: RefreshIndicator(
            onRefresh: () => orders.fetchOrders(page: orders.meta.currentPage),
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 120),
              children: [
                const AnimatedReveal(
                  child: SectionHeader(
                    title: 'Orders',
                    subtitle: 'Follow fulfillment and customer activity.',
                  ),
                ),
                const SizedBox(height: 16),
                AnimatedReveal(
                  delay: const Duration(milliseconds: 70),
                  child: PremiumCard(
                    child: Column(
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: AppPill(
                                label: '${orders.meta.total} orders',
                                icon: Icons.receipt_long_outlined,
                                background: AppPalette.primarySoft,
                                foreground: AppPalette.primary,
                              ),
                            ),
                            const SizedBox(width: 8),
                            IconButton(
                              onPressed: _pickDate,
                              style: IconButton.styleFrom(
                                backgroundColor: AppPalette.primarySoft,
                                foregroundColor: AppPalette.primary,
                              ),
                              icon: const Icon(Icons.event_outlined),
                            ),
                            const SizedBox(width: 8),
                            IconButton(
                              onPressed: () => orders.fetchOrders(
                                page: orders.meta.currentPage,
                              ),
                              style: IconButton.styleFrom(
                                backgroundColor: AppPalette.surface,
                                foregroundColor: AppPalette.textPrimary,
                              ),
                              icon: const Icon(Icons.refresh),
                            ),
                          ],
                        ),
                        if (orders.selectedDate != null) ...[
                          const SizedBox(height: 10),
                          Row(
                            children: [
                              AppPill(
                                label: DateFormat(
                                  'MMM d, yyyy',
                                ).format(orders.selectedDate!),
                                icon: Icons.calendar_today_outlined,
                              ),
                              const SizedBox(width: 8),
                              TextButton(
                                onPressed: () => orders.setDate(null),
                                child: const Text('Clear'),
                              ),
                            ],
                          ),
                        ],
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                SizedBox(
                  height: 48,
                  child: ListView.separated(
                    scrollDirection: Axis.horizontal,
                    itemCount: _tabs.length,
                    separatorBuilder: (_, index) => const SizedBox(width: 8),
                    itemBuilder: (context, index) {
                      final tab = _tabs[index];
                      return ChoiceChip(
                        label: Text(tab.$2),
                        selected: orders.currentFilter == tab.$1,
                        onSelected: (_) => orders.setFilter(tab.$1),
                      );
                    },
                  ),
                ),
                const SizedBox(height: 16),
                if (orders.errorMessage != null)
                  PremiumCard(
                    color: AppPalette.dangerSoft,
                    child: Row(
                      children: [
                        const Icon(
                          Icons.error_outline,
                          color: AppPalette.danger,
                        ),
                        const SizedBox(width: 8),
                        Expanded(child: Text(orders.errorMessage!)),
                      ],
                    ),
                  ),
                if (orders.isLoading && orders.orders.isEmpty)
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 40),
                    child: Center(child: CircularProgressIndicator()),
                  )
                else if (orders.orders.isEmpty)
                  const EmptyStateCard(
                    icon: Icons.receipt_long_outlined,
                    title: 'No orders found',
                    subtitle:
                        'Try another filter or refresh to fetch the latest orders.',
                  )
                else ...[
                  ...orders.orders.asMap().entries.map(
                    (entry) => AnimatedReveal(
                      delay: Duration(
                        milliseconds:
                            100 + ((entry.key > 6 ? 6 : entry.key) * 35),
                      ),
                      child: Padding(
                        padding: const EdgeInsets.only(bottom: 12),
                        child: _OrderCard(order: entry.value),
                      ),
                    ),
                  ),
                  const SizedBox(height: 6),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: orders.meta.currentPage > 1
                              ? () =>
                                    orders.goToPage(orders.meta.currentPage - 1)
                              : null,
                          icon: const Icon(Icons.chevron_left),
                          label: const Text('Previous'),
                        ),
                      ),
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 12),
                        child: Text(
                          '${orders.meta.currentPage}/${orders.meta.lastPage}',
                        ),
                      ),
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed:
                              orders.meta.currentPage < orders.meta.lastPage
                              ? () =>
                                    orders.goToPage(orders.meta.currentPage + 1)
                              : null,
                          icon: const Icon(Icons.chevron_right),
                          label: const Text('Next'),
                        ),
                      ),
                    ],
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

class _OrderCard extends StatelessWidget {
  final OrderModel order;

  const _OrderCard({required this.order});

  @override
  Widget build(BuildContext context) {
    return PremiumCard(
      onTap: () => Navigator.push(
        context,
        MaterialPageRoute(builder: (_) => OrderDetailScreen(orderId: order.id)),
      ),
      gradient: const LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [AppPalette.surface, AppPalette.infoSoft],
      ),
      child: Column(
        children: [
          Row(
            children: [
              CircleAvatar(
                radius: 22,
                backgroundColor: AppPalette.primarySoft,
                child: Text(
                  order.customerName.isEmpty
                      ? 'G'
                      : order.customerName[0].toUpperCase(),
                  style: const TextStyle(
                    color: AppPalette.primary,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Order #${order.id}',
                      style: const TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 16,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      order.customerName,
                      style: const TextStyle(color: AppPalette.textSecondary),
                    ),
                  ],
                ),
              ),
              _StatusBadge(status: order.status),
            ],
          ),
          const SizedBox(height: 14),
          Row(
            children: [
              AppPill(
                label: DateFormat('MMM d, h:mm a').format(order.createdAt),
                icon: Icons.schedule_outlined,
              ),
              const Spacer(),
              Text(
                '${order.totalPrice.toStringAsFixed(2)} MAD',
                style: const TextStyle(
                  fontSize: 18,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ],
          ),
          if (order.items.isNotEmpty) ...[
            const SizedBox(height: 12),
            Align(
              alignment: Alignment.centerLeft,
              child: Text(
                order.items
                    .map((i) => '${i.quantity}x ${i.productName}')
                    .join(' | '),
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontSize: 12,
                  color: AppPalette.textSecondary,
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _StatusBadge extends StatelessWidget {
  final String status;

  const _StatusBadge({required this.status});

  @override
  Widget build(BuildContext context) {
    final lower = status.toLowerCase();
    final background = switch (lower) {
      'new' || 'pending' => AppPalette.warningSoft,
      'processing' || 'preparing' => AppPalette.infoSoft,
      'completed' || 'delivered' => AppPalette.successSoft,
      'cancelled' => AppPalette.dangerSoft,
      _ => AppPalette.primarySoft,
    };
    final foreground = switch (lower) {
      'new' || 'pending' => AppPalette.warning,
      'processing' || 'preparing' => AppPalette.info,
      'completed' || 'delivered' => AppPalette.success,
      'cancelled' => AppPalette.danger,
      _ => AppPalette.primary,
    };

    return AppPill(
      label: status.toUpperCase(),
      background: background,
      foreground: foreground,
    );
  }
}
