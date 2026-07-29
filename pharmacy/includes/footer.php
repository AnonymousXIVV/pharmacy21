</main>

<footer class="bg-white border-t border-rx-border mt-20">
  <div class="w-full max-w-[1920px] mx-auto px-4 sm:px-6 lg:px-10 xl:px-14 py-14">
    <div class="grid grid-cols-2 md:grid-cols-5 gap-8">
      <div class="col-span-2">
        <div class="flex items-center gap-2.5 mb-4">
          <div class="w-8 h-8 rounded-xl flex items-center justify-center" style="background:linear-gradient(135deg,#4D82F0,#0D9488);">
            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-3-3v6m-7 2a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2H9.414a1 1 0 00-.707.293L5.293 8.707A1 1 0 005 9.414V19z"/>
            </svg>
          </div>
          <span class="text-[18px] font-bold text-rx-text">Grand<span class="text-rx-brand">RX</span></span>
        </div>
        <p class="text-sm leading-relaxed max-w-xs text-rx-muted">Your trusted online pharmacy. Quality medicines, vitamins and health products delivered with care.</p>
        <div class="mt-5 flex flex-wrap gap-3 text-xs text-rx-dim">
          <span class="flex items-center gap-1.5">
            <svg class="w-3.5 h-3.5 text-rx-green" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
            GPhC Registered
          </span>
          <span class="flex items-center gap-1.5">
            <svg class="w-3.5 h-3.5 text-rx-brand" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            SSL Secured
          </span>
          <span class="flex items-center gap-1.5">
            <svg class="w-3.5 h-3.5 text-rx-brand" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
            Fast Dispatch
          </span>
        </div>
      </div>

      <div>
        <h4 class="text-xs font-semibold uppercase tracking-widest mb-4 text-rx-dim">Shop</h4>
        <ul class="space-y-2.5 text-sm text-rx-muted">
          <li><a href="/products" class="hover:text-rx-text transition-colors">All Products</a></li>
          <li><a href="/products?cat=otc" class="hover:text-rx-text transition-colors">Over-the-Counter</a></li>
          <li><a href="/products?cat=vitamins" class="hover:text-rx-text transition-colors">Vitamins &amp; Supplements</a></li>
          <li><a href="/products?cat=prescription" class="hover:text-rx-text transition-colors">Prescriptions</a></li>
          <li><a href="/products?cat=weight" class="hover:text-rx-text transition-colors">Weight Management</a></li>
        </ul>
      </div>

      <div>
        <h4 class="text-xs font-semibold uppercase tracking-widest mb-4 text-rx-dim">Account</h4>
        <ul class="space-y-2.5 text-sm text-rx-muted">
          <li><a href="/register" class="hover:text-rx-text transition-colors">Create Account</a></li>
          <li><a href="/login" class="hover:text-rx-text transition-colors">Sign In</a></li>
          <li><a href="/account" class="hover:text-rx-text transition-colors">My Orders</a></li>
          <li><a href="/cart" class="hover:text-rx-text transition-colors">My Cart</a></li>
        </ul>
      </div>

      <div>
        <h4 class="text-xs font-semibold uppercase tracking-widest mb-4 text-rx-dim">Support</h4>
        <ul class="space-y-2.5 text-sm text-rx-muted">
          <li><span>Mon–Fri 9am–6pm</span></li>
          <li><a href="mailto:support@grandrx.com" class="hover:text-rx-text transition-colors">support@grandrx.com</a></li>
          <li><a href="#" class="hover:text-rx-text transition-colors">Delivery Information</a></li>
          <li><a href="#" class="hover:text-rx-text transition-colors">Returns Policy</a></li>
        </ul>
      </div>
    </div>

    <div class="mt-12 pt-6 flex flex-col sm:flex-row justify-between items-center gap-4 border-t border-rx-border">
      <p class="text-xs text-rx-dim">© <?= date('Y') ?> GrandRX Pharmacy Ltd. All rights reserved.</p>
      <p class="text-xs text-rx-dim">Always read the label. Use only as directed. If symptoms persist, consult your healthcare professional.</p>
    </div>
  </div>
</footer>
<script>
(function(){
  try {
    fetch('/api/track/view', {
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body: JSON.stringify({
        path: window.location.pathname + window.location.search,
        referrer: document.referrer || ''
      }),
      keepalive: true
    });
  } catch(e){}
})();
</script>
</body>
</html>
