document.addEventListener('DOMContentLoaded', () => {
  const {safe, date, money, number, paymentStatuses, paymentBadge} = ReGenCommerce;
  const interpolate = (text, values) => text.replace(/\{([a-z]+)\}/g, (placeholder, field) => values[field] ?? placeholder);
  const paymentText = key => ReGenText.get('payments.' + key);
  const local = key => safe(paymentText(key));
  const statusText = status => paymentText('status.'+status) || paymentText('status.unknown');
  const historyLabel = safe(ReGenText.get('nav.payments'));
  const list = document.getElementById('payment-history');
  const result = document.getElementById('payment-return');
  const notice = document.getElementById('payment-status');
  const form = document.getElementById('payment-filters');
  const cancelDialog = document.getElementById('payment-cancel-dialog');
  const cancelFeedback = document.getElementById('payment-cancel-feedback');
  const keepCheckout = cancelDialog.querySelector('[data-keep-checkout]');
  const confirmCancel = cancelDialog.querySelector('[data-confirm-payment-cancel]');
  const params = new URLSearchParams(location.search);
  const resultPage = location.pathname.replace(/\/$/,'') === '/payments/result';
  const orderParam = params.get('order') || '';
  let reference = /^RG-[a-f0-9]{32}$/.test(orderParam) ? orderParam : '';
  let page = Math.max(1, Number.parseInt(params.get('page'),10) || 1);
  let generation = 0, timer, checks = 0, lastStatus;
  let cancelReference = '', cancelling = false;

  document.getElementById('payment-history-heading').hidden = resultPage;
  document.getElementById('payment-history-view').hidden = resultPage;
  document.title = (resultPage ? paymentText('result') : ReGenText.get('nav.payments')) + ' | K-Store';
  for (const value of Object.keys(paymentStatuses)) {
    if (value !== 'cancelled') form.elements.status.add(new Option(statusText(value),value));
  }
  for (const key of ['q','status','days']) form.elements[key].value = params.get(key) || '';
  let filters = Object.fromEntries(new FormData(form));

  const icon = (body) => `<svg viewBox="0 0 24 24" class="ui-icon" aria-hidden="true">${body}</svg>`;
  const receiptIcon = icon('<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Zm3 5h6m-6 4h6"/>');
  const pending = item => ['creating','pending'].includes(item?.status);
  const shortReference = value => value.slice(0,12)+'…'+value.slice(-6);
  const resume = item => item.checkoutUrl
    ? `<a class="btn btn-secondary" href="${safe(item.checkoutUrl)}" rel="noreferrer">${safe(ReGenText.get('store.checkout'))}</a>` : '';
  const cancelButton = item => item.canCancel
    ? `<button type="button" class="btn btn-secondary" data-cancel-payment="${safe(item.reference)}">${local('cancel')}</button>` : '';

  function renderResult(item) {
    result.hidden = !(resultPage || reference);
    if (result.hidden) return;
    const tag = resultPage ? 'h1' : 'h2';
    if (!item) {
      result.innerHTML = `<article class="payment-result"><${tag}>${safe(paymentText('notFound'))}</${tag}><p>${safe(paymentText('notFoundHint'))}</p><a class="btn btn-secondary" href="/store/payments">${historyLabel}</a></article>`;
      return;
    }
    const success = item.status === 'paid' && item.delivered;
    const title = success ? paymentText('success') : item.status === 'paid' ? paymentText('received') : statusText(item.status);
    const descriptions = {
      creating:'preparing', pending:'waiting', paid:success?'delivered':'deliveryHelp',
      failed:'notCompleted', unavailable:'restart', link_expired:'restart', cancelled:'cancelled',
    };
    const action = success ? `<a class="btn btn-primary" href="/store#your-packages">${local('viewPackages')}</a>`
      : resume(item) || `<a class="btn btn-secondary" href="/store">${local('backToStore')}</a>`;
    result.innerHTML = `<article class="payment-result${success?' is-success':''}">
      <span class="payment-result-icon">${success ? icon('<path d="m5 12 4 4L19 6"/>') : receiptIcon}</span>
      <${tag}>${safe(title)}</${tag}>
      ${descriptions[item.status] ? `<p>${local(descriptions[item.status])}</p>` : ''}
      <dl class="payment-receipt">
        <div><dt>${local('package')}</dt><dd>${safe(item.package)}</dd></div>
        <div><dt>${local(item.paidAt?'amountPaid':'orderAmount')}</dt><dd>${safe(money(item.amountMinor,item.currency))}</dd></div>
        ${item.refundedMinor ? `<div><dt>${local('status.refunded')}</dt><dd>${safe(money(item.refundedMinor,item.currency))}</dd></div>` : ''}
        <div class="payment-receipt-reference"><dt>${local('reference')}</dt><dd class="payment-reference">${safe(item.reference)}</dd></div>
      </dl>
      <div class="payment-result-actions">${action}
        ${pending(item) ? `<button class="btn btn-secondary" type="button" data-refresh-result>${local('checkStatus')}</button>` : ''}
        ${cancelButton(item)}
        <a class="text-link" href="/store/payments">${historyLabel}</a>
      </div></article>`;
    if (success && lastStatus !== 'paid') window.dispatchEvent(new CustomEvent('regen:wallet-changed'));
    lastStatus = item.status;
  }

  function renderHistory(data) {
    if (!data.items.length) {
      const filtered = Object.values(filters).some(Boolean);
      list.innerHTML = `<div class="token-empty"><h2>${safe(paymentText(filtered ? 'noMatches' : 'empty'))}</h2>
        <p>${safe(paymentText(filtered ? 'noMatchesHint' : 'emptyHint'))}</p></div>`;
      return;
    }
    const maxPage = Math.max(1,Math.ceil(data.total / data.pageSize));
    const first = (data.page-1)*data.pageSize+1;
    const last = first+data.items.length-1;
    list.innerHTML = `<ol class="payment-list">${data.items.map(item => `<li>
      <div class="payment-list-identity"><span class="payment-row-icon">${receiptIcon}</span><div>
        <h3>${safe(item.package)}</h3><time>${safe(date(item.paidAt || item.createdAt))}</time>
        <small class="payment-reference" title="${safe(item.reference)}">${safe(shortReference(item.reference))}</small></div></div>
      <div class="payment-list-total"><strong>${safe(money(item.amountMinor,item.currency))}</strong>
        ${paymentBadge(item.status,statusText(item.status))}
        ${item.refundedMinor ? `<small>${local('status.refunded')} ${safe(money(item.refundedMinor,item.currency))}</small>` : ''}</div>
      <div class="payment-row-actions">
        <a class="payment-row-link text-link" href="?order=${encodeURIComponent(item.reference)}" data-payment-order="${safe(item.reference)}">${local('details')} <span aria-hidden="true">→</span></a>
        ${cancelButton(item)}
      </div>
    </li>`).join('')}</ol>
      <nav class="payment-pagination" aria-label="${local('pages')}">
        <span>${safe(interpolate(paymentText('range'),{first:number(first),last:number(last),total:number(data.total)}))}</span>
        <div><button class="btn btn-secondary" type="button" data-payment-page="-1" ${page<=1?'disabled':''}>${safe(ReGenText.get('store.previous'))}</button>
        <span>${safe(interpolate(ReGenText.get('store.pageCount'),{page:number(page),total:number(maxPage)}))}</span>
        <button class="btn btn-secondary" type="button" data-payment-page="1" ${page>=maxPage?'disabled':''}>${safe(ReGenText.get('store.next'))}</button></div>
      </nav>`;
  }

  function updateAddress() {
    if (resultPage) return;
    const search = new URLSearchParams(Object.entries({...filters, page:page>1?page:'', order:reference}).filter(([,value]) => value));
    window.history.replaceState(null,'',location.pathname+(search.size?'?'+search:''));
  }

  async function load({scroll = false, quiet = false} = {}) {
    if (cancelDialog.open) return;
    const request = ++generation;
    clearTimeout(timer);
    if (!quiet) {
      notice.textContent = paymentText('loading');
      list.setAttribute('aria-busy','true');
    }
    try {
      const data = await Api.getPayments(page,reference,resultPage?{view:'result'}:filters);
      if (request !== generation) return;
      if (!data.success) throw new Error(data.message || (window.ReGenText?.get('payments.loadFailed','Unable to load payments.')??'Unable to load payments.'));
      notice.textContent = '';
      renderResult(data.selected);
      if (!resultPage) {
        page = data.page;
        if (!quiet) renderHistory(data);
        updateAddress();
      }
      if (scroll && !result.hidden) result.scrollIntoView({block:'start'});
      if (pending(data.selected) && !document.hidden && ++checks < 12) timer = setTimeout(() => load({quiet:true}),4000);
    } catch (error) {
      if (request !== generation) return;
      notice.textContent = error.message;
      if (resultPage && result.hidden) {
        result.hidden = false;
        result.innerHTML = `<article class="payment-result"><h1>${safe(paymentText('checkFailed'))}</h1><div class="payment-result-actions"><button class="btn btn-secondary" type="button" data-refresh-result>${safe(ReGenText.get('common.retry'))}</button><a class="text-link" href="/store/payments">${historyLabel}</a></div></article>`;
      }
    } finally {
      if (request === generation) list.removeAttribute('aria-busy');
    }
  }
  function applyFilters() {
    filters = Object.fromEntries(new FormData(form));
    reference = '';
    page = 1;
    checks = 0;
    load();
  }
  form.addEventListener('submit', event => { event.preventDefault(); applyFilters(); });
  document.getElementById('reset-payment-filters').onclick = () => { form.reset(); applyFilters(); };
  document.getElementById('refresh-payments').onclick = () => { checks = 0; load(); };
  function openCancellation(event) {
    const button = event.target.closest('[data-cancel-payment]');
    if (!button) return;
    clearTimeout(timer);
    ++generation;
    list.removeAttribute('aria-busy');
    cancelReference = button.dataset.cancelPayment;
    cancelFeedback.hidden = true;
    cancelDialog.showModal();
  }
  result.addEventListener('click',openCancellation);
  list.addEventListener('click',openCancellation);
  keepCheckout.onclick = () => {
    cancelDialog.close();
    if (reference) timer = setTimeout(() => load({quiet:true}),4000);
  };
  cancelDialog.addEventListener('cancel', event => {
    event.preventDefault();
    if (!cancelling) keepCheckout.click();
  });
  confirmCancel.onclick = async () => {
    if (cancelling) return;
    cancelling = true;
    confirmCancel.disabled = keepCheckout.disabled = true;
    cancelFeedback.hidden = false;
    cancelFeedback.textContent = paymentText('cancelling');
    let data;
    try {
      await Api.getMe();
      data = await Api.cancelPayment(cancelReference);
    } catch {
      data = {success:false};
    } finally {
      cancelling = false;
      confirmCancel.disabled = keepCheckout.disabled = false;
    }
    if (!data.success && !['PAYMENT_CANCEL_CONFLICT','PAYMENT_NOT_FOUND'].includes(data.code)) {
      cancelFeedback.textContent = paymentText('cancelFailed');
      return;
    }
    cancelDialog.close();
    if (data.success && !resultPage && reference === cancelReference) reference = '';
    checks = 0;
    await load();
    notice.textContent = paymentText(data.success ? 'cancelled' : 'cancelConflict');
    if (resultPage) {
      const title = result.querySelector('h1');
      title?.setAttribute('tabindex','-1');
      title?.focus();
    } else {
      document.getElementById('refresh-payments').focus();
    }
  };
  result.addEventListener('click',event => {
    if (event.target.closest('[data-refresh-result]')) { checks = 0; load(); }
  });
  list.addEventListener('click',event => {
    const link = event.target.closest('[data-payment-order]');
    if (link && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
      event.preventDefault();
      reference = link.dataset.paymentOrder;
      checks = 0;
      load({scroll:true});
    }
    const button = event.target.closest('[data-payment-page]');
    if (button) { page += Number(button.dataset.paymentPage); load(); }
  });
  document.addEventListener('visibilitychange',() => {
    if (document.hidden) clearTimeout(timer);
    else if (reference) load({quiet:true});
  });
  window.addEventListener('pagehide',() => clearTimeout(timer));
  load();
});
