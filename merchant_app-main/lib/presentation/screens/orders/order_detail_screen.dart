import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../../../data/models/order_item_model.dart';
import '../../../data/models/order_model.dart';
import '../../../domain/providers/order_provider.dart';
import '../../widgets/modern_ui.dart';

class OrderDetailScreen extends StatefulWidget {
  final int orderId;

  const OrderDetailScreen({super.key, required this.orderId});

  @override
  State<OrderDetailScreen> createState() => _OrderDetailScreenState();
}

class _OrderDetailScreenState extends State<OrderDetailScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<OrderProvider>().fetchOrderDetail(widget.orderId);
    });
  }

  @override
  void dispose() {
    context.read<OrderProvider>().clearSelectedOrder();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final provider = context.watch<OrderProvider>();
    final order = provider.selectedOrder;

    return Scaffold(
      backgroundColor: AppPalette.background,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        title: Text('Order #${widget.orderId}'),
      ),
      bottomNavigationBar: order == null
          ? null
          : SafeArea(
              minimum: const EdgeInsets.fromLTRB(16, 8, 16, 16),
              child: _BottomActions(order: order),
            ),
      body: PageBackdrop(
        child: provider.isDetailLoading && order == null
            ? const Center(child: CircularProgressIndicator())
            : order == null
            ? const Center(child: Text('Unable to load order details.'))
            : ListView(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 120),
                children: [
                  AnimatedReveal(
                    child: PremiumCard(
                      gradient: const LinearGradient(
                        begin: Alignment.topLeft,
                        end: Alignment.bottomRight,
                        colors: [AppPalette.surface, AppPalette.primarySoft],
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              CircleAvatar(
                                radius: 24,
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
                                      order.customerName,
                                      style: const TextStyle(
                                        fontSize: 18,
                                        fontWeight: FontWeight.w900,
                                      ),
                                    ),
                                    const SizedBox(height: 2),
                                    Text(
                                      DateFormat(
                                        'MMM d, yyyy | h:mm a',
                                      ).format(order.createdAt),
                                      style: const TextStyle(
                                        color: AppPalette.textSecondary,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              _StatusBadge(status: order.status),
                            ],
                          ),
                          const SizedBox(height: 16),
                          Row(
                            children: [
                              Expanded(
                                child: AppPill(
                                  label: order.phone ?? 'No phone',
                                  icon: Icons.phone_outlined,
                                ),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: AppPill(
                                  label:
                                      '${order.totalPrice.toStringAsFixed(2)} MAD',
                                  icon: Icons.attach_money_rounded,
                                  background: AppPalette.primarySoft,
                                  foreground: AppPalette.primary,
                                ),
                              ),
                            ],
                          ),
                          if (order.address != null &&
                              order.address!.trim().isNotEmpty) ...[
                            const SizedBox(height: 12),
                            Text(
                              order.address!,
                              style: const TextStyle(
                                color: AppPalette.textSecondary,
                              ),
                            ),
                          ],
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  AnimatedReveal(
                    delay: const Duration(milliseconds: 90),
                    child: PremiumCard(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const SectionHeader(
                            title: 'Order Items',
                            subtitle: 'Products included in this order',
                          ),
                          const SizedBox(height: 12),
                          ...order.items.map(
                            (item) => _OrderItemRow(item: item),
                          ),
                          const Divider(height: 24),
                          Row(
                            children: [
                              const Expanded(
                                child: Text(
                                  'Total',
                                  style: TextStyle(
                                    fontWeight: FontWeight.w800,
                                    fontSize: 18,
                                  ),
                                ),
                              ),
                              Text(
                                '${order.totalPrice.toStringAsFixed(2)} MAD',
                                style: const TextStyle(
                                  fontWeight: FontWeight.w900,
                                  fontSize: 18,
                                  color: AppPalette.primary,
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                  if (order.notes != null &&
                      order.notes!.trim().isNotEmpty) ...[
                    const SizedBox(height: 16),
                    AnimatedReveal(
                      delay: const Duration(milliseconds: 140),
                      child: PremiumCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const SectionHeader(title: 'Customer Notes'),
                            const SizedBox(height: 12),
                            Text(
                              order.notes!,
                              style: const TextStyle(
                                color: AppPalette.textSecondary,
                                height: 1.5,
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
    );
  }
}

class _OrderItemRow extends StatelessWidget {
  final OrderItemModel item;

  const _OrderItemRow({required this.item});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Row(
        children: [
          Container(
            width: 44,
            height: 44,
            decoration: BoxDecoration(
              color: AppPalette.primarySoft,
              borderRadius: BorderRadius.circular(14),
            ),
            alignment: Alignment.center,
            child: Text(
              '${item.quantity}x',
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
                  item.productName,
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                if (item.variantLabels.isNotEmpty)
                  Text(
                    item.variantLabels.values
                        .where((value) => value != null)
                        .join(' / '),
                    style: const TextStyle(
                      fontSize: 12,
                      color: AppPalette.textSecondary,
                    ),
                  ),
              ],
            ),
          ),
          Text(
            '${item.subtotal.toStringAsFixed(2)} MAD',
            style: const TextStyle(fontWeight: FontWeight.w700),
          ),
        ],
      ),
    );
  }
}

class _BottomActions extends StatelessWidget {
  final OrderModel order;

  const _BottomActions({required this.order});

  @override
  Widget build(BuildContext context) {
    final provider = context.watch<OrderProvider>();
    final status = order.status.toLowerCase();

    if (status == 'completed' ||
        status == 'delivered' ||
        status == 'cancelled') {
      return const SizedBox.shrink();
    }

    return PremiumCard(
      padding: const EdgeInsets.all(12),
      child: Row(
        children: [
          if (status == 'new' || status == 'pending')
            Expanded(
              child: ElevatedButton(
                onPressed: provider.isLoading
                    ? null
                    : () => _updateStatus(context, 'processing'),
                child: const Text('Start Preparing'),
              ),
            ),
          if (status == 'processing' || status == 'preparing')
            Expanded(
              child: ElevatedButton(
                onPressed: provider.isLoading
                    ? null
                    : () => _updateStatus(context, 'completed'),
                child: const Text('Mark Completed'),
              ),
            ),
          if (status == 'new' ||
              status == 'pending' ||
              status == 'processing' ||
              status == 'preparing') ...[
            const SizedBox(width: 10),
            Expanded(
              child: OutlinedButton(
                onPressed: provider.isLoading
                    ? null
                    : () => _updateStatus(context, 'cancelled'),
                style: OutlinedButton.styleFrom(
                  foregroundColor: AppPalette.danger,
                ),
                child: const Text('Cancel'),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Future<void> _updateStatus(BuildContext context, String status) async {
    final success = await context.read<OrderProvider>().updateOrderStatus(
      order.id,
      status,
    );
    if (!context.mounted) {
      return;
    }

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          success
              ? 'Order updated to $status'
              : (context.read<OrderProvider>().errorMessage ??
                    'Unable to update order'),
        ),
        backgroundColor: success ? null : AppPalette.danger,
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
