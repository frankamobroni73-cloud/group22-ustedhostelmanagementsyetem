<?php
require __DIR__ . '/payment_gateway.php';
require_login();
$admin=$_SESSION['role']==='admin';
$error=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        verify_csrf();
        $id=(int)field('refund_id');
        $refund=refund_record($id);
        $owner=query('SELECT user_id FROM bookings WHERE booking_id=?',[$refund['booking_id']])->fetchColumn();
        if(!$admin && (int)$owner !== (int)$_SESSION['user_id']){throw new RuntimeException('Refund not found.');}
        $client=new PaystackClient();
        if(field('action')==='sync'){flash('Refund status: '.sync_refund($id,$client).'.');}
        else{
            if(!$admin){throw new RuntimeException('Only administrators can approve or reject refunds.');}
            decide_refund($id,(int)$_SESSION['user_id'],field('decision'),field('note'),$client);
            flash('Refund decision saved. Paystack will confirm the final outcome.');
        }
        redirect('refunds.php');
    }catch(Throwable $e){$error=action_error($e);}
}
$refunds=query('SELECT f.*,p.amount,p.booking_id,u.full_name,g.mode FROM refunds f JOIN payments p ON p.payment_id=f.payment_id JOIN bookings b ON b.booking_id=p.booking_id JOIN users u ON u.user_id=b.user_id JOIN gateway_transactions g ON g.payment_id=p.payment_id'.($admin?'':' WHERE b.user_id=?').' ORDER BY f.refund_id DESC',$admin?[]:[$_SESSION['user_id']])->fetchAll();
page_start($admin?'Manage refunds':'Your refund requests');
?>
<p class="muted">Full refunds return the payment through Paystack. The booking stays reserved until Paystack confirms completion, then it is cancelled automatically. Processing and bank settlement may take time.</p><?php show_error($error); ?>
<?php if(!$refunds): ?><div class="empty">No refund requests yet. Request a refund from a verified online payment on the <a href="payments.php">Payments page</a>.</div><?php endif; ?>
<div class="cards"><?php foreach($refunds as $refund): $id=(int)$refund['refund_id']; ?><article class="card"><p class="eyebrow">REFUND #<?= $id ?> &middot; <?= escape($refund['mode']) ?> MODE</p><h2><?= escape(money($refund['amount'])) ?></h2><p>Booking #<?= (int)$refund['booking_id'] ?><?php if($admin): ?><br><?= escape($refund['full_name']) ?><?php endif; ?></p><span class="badge"><?= escape($refund['status']) ?></span><p><?= escape($refund['reason']) ?></p><p class="help">Requested <?= escape($refund['created_at']) ?><br>Reference: <?= escape($refund['reference']) ?></p><?php if($refund['admin_note']): ?><p>Administrator note: <?= escape($refund['admin_note']) ?></p><?php endif; ?>
<?php if($refund['status']==='needs-attention'): ?><div class="alert">Paystack needs additional customer details. The administrator must resolve this securely in the Paystack dashboard, then check the status here.</div><?php elseif($refund['status']==='failed'): ?><div class="alert">The refund failed. Contact the administrator to resolve it with Paystack. The booking remains reserved.</div><?php elseif(in_array($refund['status'],['submitting','unknown'],true)): ?><div class="alert">The outcome is not yet confirmed. Check the status before any retry. Retrying approval reuses this refund reference to prevent duplicates.</div><?php endif; ?>
<?php if($admin && in_array($refund['status'],['requested','unknown','submitting'],true)): ?><form method="post"><?php csrf(); ?><input type="hidden" name="refund_id" value="<?= $id ?>"><label for="note-<?= $id ?>">Administrator note</label><textarea id="note-<?= $id ?>" name="note" minlength="5" maxlength="1000" required rows="3"></textarea><div class="actions"><button name="decision" value="approve"><?= $refund['status']!=='requested'?'Retry same refund':'Approve full refund' ?></button><?php if($refund['status']==='requested'): ?><button class="secondary" name="decision" value="reject">Reject request</button><?php endif; ?></div></form><?php endif; ?>
<?php if($refund['approved_by'] && !in_array($refund['status'],['rejected','processed'],true)): ?><form method="post"><?php csrf(); ?><input type="hidden" name="refund_id" value="<?= $id ?>"><input type="hidden" name="action" value="sync"><button class="secondary">Check refund status</button></form><?php endif; ?></article><?php endforeach; ?></div>
<?php page_end(); ?>
