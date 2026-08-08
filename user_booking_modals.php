<?php
// user_booking_modals.php
// This file contains all modals for user booking actions

// Check if we have bookings data
if (!isset($bookings) || !is_array($bookings)) {
    return;
}

foreach ($bookings as $booking): 
    $display_status = $booking['display_status'] ?? $booking['status'];
    $end_date = isset($booking['estimated_return_date']) && $booking['estimated_return_date'] != '0000-00-00' ? 
                date('M d, Y', strtotime($booking['estimated_return_date'])) : 'Not set';
?>

<!-- Receipt Confirmation Modal -->
<?php if ($booking['status'] == 'ready' && $booking['delivery_type'] == 'delivery' && empty($booking['user_received_at'])): ?>
<div class="modal fade" id="receiptModal<?php echo $booking['id']; ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Receipt of Items</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                    <p class="mb-3">Please confirm that you have received the rental items and check their condition.</p>
                    <div class="mb-3">
                        <label class="form-label">Item Condition</label>
                        <select name="receipt_condition" class="form-select" required>
                            <option value="excellent">Excellent - Perfect condition</option>
                            <option value="good" selected>Good - Minor wear, as expected</option>
                            <option value="fair">Fair - Noticeable wear</option>
                            <option value="damaged">Damaged - Issues noted</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes (Optional)</label>
                        <textarea name="receipt_notes" class="form-control" rows="3" 
                                  placeholder="Add any notes about the items received..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="confirm_receipt" class="btn btn-success">Confirm Receipt</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Pickup Confirmation Modal -->
<?php if ($booking['status'] == 'ready' && $booking['delivery_type'] == 'pickup' && empty($booking['collection_confirmed_at'])): ?>
<div class="modal fade" id="collectModal<?php echo $booking['id']; ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Pickup Collection</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                    <p class="mb-3">Please confirm that you have collected the rental items from Enku Design shop.</p>
                    <div class="mb-3">
                        <label class="form-label">Collection Time (Approximate)</label>
                        <input type="time" name="collection_time" class="form-control" 
                               value="<?php echo date('H:i'); ?>">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="confirm_pickup" class="btn btn-success">Confirm Pickup</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Return Modal -->
<?php if (in_array($booking['status'], ['active', 'ending_soon', 'overdue'])): ?>
<div class="modal fade" id="returnModal<?php echo $booking['id']; ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Request Return</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                    <div class="mb-3">
                        <label class="form-label">Preferred Return Date</label>
                        <input type="date" name="return_date" class="form-control" 
                               min="<?php echo date('Y-m-d'); ?>" 
                               value="<?php echo $booking['days_remaining'] > 0 ? date('Y-m-d', strtotime($booking['estimated_return_date'])) : date('Y-m-d'); ?>" 
                               required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Return Method</label>
                        <select name="return_method" class="form-select" required>
                            <option value="shop">Return at Enku Design Shop (Free)</option>
                            <option value="enku_delivery">Enku Delivery Pickup (Fee: ETB 300)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes (Optional)</label>
                        <textarea name="return_notes" class="form-control" rows="3" 
                                  placeholder="Add any notes about the return..."></textarea>
                    </div>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Late returns may incur additional fees.</strong><br>
                        Current due date: <?php echo $end_date; ?><br>
                        Days remaining: <?php echo $booking['days_remaining'] > 0 ? $booking['days_remaining'] : 'Overdue'; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="request_return" class="btn btn-primary">Submit Request</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Extend Modal -->
<?php if (in_array($booking['status'], ['active', 'ending_soon', 'overdue'])): ?>
<div class="modal fade" id="extendModal<?php echo $booking['id']; ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Extend Rental Period</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                    <div class="mb-3">
                        <label class="form-label">Extension Days</label>
                        <select name="extension_days" class="form-select" required>
                            <option value="1">1 day</option>
                            <option value="2">2 days</option>
                            <option value="3">3 days</option>
                            <option value="7">1 week</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reason for Extension (Optional)</label>
                        <textarea name="extension_reason" class="form-control" rows="3" 
                                  placeholder="Why do you need to extend the rental?"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="extend_rental" class="btn btn-primary">Request Extension</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Cancel Modal -->
<?php if (in_array($booking['status'], ['pending', 'confirmed'])): ?>
<div class="modal fade" id="cancelModal<?php echo $booking['id']; ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Cancel Booking</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                    <p class="mb-3">Are you sure you want to cancel this booking?</p>
                    <div class="mb-3">
                        <label class="form-label">Reason for Cancellation (Optional)</label>
                        <textarea name="cancel_reason" class="form-control" rows="3" 
                                  placeholder="Please tell us why you're cancelling..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Keep Booking</button>
                    <button type="submit" name="cancel_booking" class="btn btn-danger">Cancel Booking</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php endforeach; ?>