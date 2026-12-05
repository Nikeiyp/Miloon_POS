export default function pos(initial) {
    return {
        user: initial.user,
        checkoutUrl: initial.checkoutUrl,
        categories: initial.categories,
        products: initial.products,

        search: '',
        activeCategory: null, // null = semua kategori
        orderType: 'dine_in',
        payment: 'cash',
        note: '',
        editingNote: false,
        cart: [],
        customer: null, // { name, whatsapp }
        now: new Date(),

        picker: { open: false, product: null, selected: [], editingKey: null },
        customerModal: { open: false, name: '', whatsapp: '', error: '' },
        payModal: { open: false, cashInput: '' },

        // ---- state checkout ----
        requestKey: null, // idempotency key untuk satu percobaan transaksi
        busy: false,
        error: '',
        inflight: null, // body yang hasilnya BELUM PASTI (koneksi putus / 5xx); dikirim ulang apa adanya
        result: null, // respons sukses dari server

        // ---- hold order ----
        holdsUrl: initial.holdsUrl,
        stockUrl: initial.stockUrl,
        holdCount: initial.holdCount,
        holdId: null, // hold yang sedang dilanjutkan (kalau ada)
        holdNumber: null,
        holds: [],
        holdsOpen: false,
        holdsLoading: false,
        holdsError: '',
        notice: '',
        toastText: '',
        toastTimer: null,

        init() {
            this.requestKey = this.newKey();
            setInterval(() => (this.now = new Date()), 30000);
            setInterval(() => this.refreshStock(), 30000);
        },

        newKey() {
            if (window.crypto?.randomUUID) return crypto.randomUUID();
            return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
                const r = (Math.random() * 16) | 0;
                return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
            });
        },

        // ---------- header ----------
        get greeting() {
            const h = this.now.getHours();
            const word = h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening';
            return `${word}, ${this.user.name}`;
        },
        get dateLabel() {
            const d = this.now.toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' });
            return `${d} · ${String(this.availableCount).padStart(2, '0')} products available`;
        },
        get clock() {
            return this.now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
        },

        // ---------- katalog ----------
        get availableCount() {
            return this.products.filter((p) => p.available).length;
        },
        get filtered() {
            const q = this.search.trim().toLowerCase();
            return this.products.filter(
                (p) =>
                    (this.activeCategory === null || p.category_id === this.activeCategory) &&
                    (q === '' || p.name.toLowerCase().includes(q)),
            );
        },
        countIn(categoryId) {
            return this.products.filter((p) => p.category_id === categoryId).length;
        },

        // ---------- format ----------
        rp(n) {
            return 'Rp' + new Intl.NumberFormat('id-ID').format(n);
        },
        k(n) {
            return n % 1000 === 0 ? n / 1000 + 'K' : new Intl.NumberFormat('id-ID').format(n);
        },
        typeLabel(type) {
            return { dine_in: 'Dine in', takeaway: 'Takeaway', whatsapp_pickup: 'WA Pickup' }[type] ?? type;
        },

        // ---------- cart ----------
        get locked() {
            return this.busy || this.inflight !== null; // cart dikunci selama hasil transaksi belum pasti
        },
        lineKey(productId, modifiers) {
            return productId + ':' + modifiers.map((m) => m.id).sort((a, b) => a - b).join(',');
        },
        unitPrice(line) {
            return line.price + line.modifiers.reduce((sum, m) => sum + m.price_delta, 0);
        },
        lineTotal(line) {
            return this.unitPrice(line) * line.qty;
        },
        get itemCount() {
            return this.cart.reduce((sum, l) => sum + l.qty, 0);
        },
        get subtotal() {
            return this.cart.reduce((sum, l) => sum + this.lineTotal(l), 0);
        },
        get total() {
            return this.subtotal; // diskon/promo ditambahkan nanti
        },

        tap(product) {
            if (this.locked || !product.available) return;
            if (product.modifiers.length > 0) return this.openPicker(product);
            this.addLine(product, []);
        },
        addLine(product, modifiers, qty = 1) {
            // Batasi sesuai stok: tidak boleh melebihi sisa yang bisa dibuat
            const real = this.products.find((p) => p.id === product.id) ?? product;
            const room = real.stock_left == null ? Infinity : real.stock_left - this.qtyInCart(real.id);

            if (room < qty) {
                this.toast(room > 0 ? `Stok ${real.name} tersisa ${real.stock_left}` : `Stok ${real.name} habis`);
                qty = Math.max(0, room);
            }

            if (qty === 0) return;

            const key = this.lineKey(product.id, modifiers);
            const existing = this.cart.find((l) => l.key === key);

            if (existing) {
                existing.qty += qty;
                return;
            }

            this.cart.push({
                key,
                product_id: product.id,
                name: product.name,
                price: product.price,
                modifiers,
                qty,
            });
        },
        qtyInCart(productId) {
            return this.cart.filter((l) => l.product_id === productId).reduce((sum, l) => sum + l.qty, 0);
        },
        left(product) {
            if (product.stock_left == null) return null;
            return Math.max(0, product.stock_left - this.qtyInCart(product.id));
        },
        async refreshStock() {
            try {
                const { res, json } = await this.request('GET', this.stockUrl);
                if (!res.ok) return;

                json.products.forEach((row) => {
                    const p = this.products.find((x) => x.id === row.id);
                    if (p) {
                        p.stock_left = row.stock_left;
                        p.available = row.available;
                    }
                });
            } catch (e) {
                // abaikan: akan dicoba lagi pada interval berikutnya
            }
        },
        inc(line) {
            if (this.locked) return;

            const real = this.products.find((p) => p.id === line.product_id);
            if (real && real.stock_left != null && this.qtyInCart(real.id) >= real.stock_left) {
                this.toast(`Stok ${real.name} tersisa ${real.stock_left}`);
                return;
            }

            line.qty++;
        },
        dec(line) {
            if (this.locked) return;
            if (line.qty > 1) line.qty--;
            else this.remove(line);
        },
        remove(line) {
            if (this.locked) return;
            this.cart = this.cart.filter((l) => l.key !== line.key);
        },
        clearCart() {
            if (this.locked) return;
            if (this.cart.length && confirm('Kosongkan order ini?')) this.resetOrder();
        },
        resetOrder() {
            this.cart = [];
            this.note = '';
            this.editingNote = false;
            this.customer = null;
            this.inflight = null;
            this.holdId = null;
            this.holdNumber = null;
            this.notice = '';
            this.requestKey = this.newKey();
            this.payModal = { open: false, cashInput: '' };
        },

        // ---------- picker topping ----------
        hasModifiers(line) {
            const p = this.products.find((x) => x.id === line.product_id);
            return !!p && p.modifiers.length > 0;
        },
        editLine(line) {
            if (this.locked) return;
            const p = this.products.find((x) => x.id === line.product_id);
            if (p) this.openPicker(p, line);
        },
        openPicker(product, line = null) {
            this.picker = {
                open: true,
                product,
                selected: line ? line.modifiers.map((m) => m.id) : [],
                editingKey: line ? line.key : null,
            };
        },
        togglePick(id) {
            const i = this.picker.selected.indexOf(id);
            if (i === -1) this.picker.selected.push(id);
            else this.picker.selected.splice(i, 1);
        },
        get pickerExtra() {
            if (!this.picker.product) return 0;
            return this.picker.product.modifiers
                .filter((m) => this.picker.selected.includes(m.id))
                .reduce((sum, m) => sum + m.price_delta, 0);
        },
        confirmPicker() {
            const product = this.picker.product;
            const modifiers = product.modifiers.filter((m) => this.picker.selected.includes(m.id));

            if (this.picker.editingKey) {
                const idx = this.cart.findIndex((l) => l.key === this.picker.editingKey);
                const qty = this.cart[idx].qty;
                const key = this.lineKey(product.id, modifiers);
                const twin = this.cart.find((l) => l.key === key && l.key !== this.picker.editingKey);

                if (twin) {
                    twin.qty += qty;
                    this.cart.splice(idx, 1);
                } else {
                    this.cart.splice(idx, 1, {
                        key,
                        product_id: product.id,
                        name: product.name,
                        price: product.price,
                        modifiers,
                        qty,
                    });
                }
            } else {
                this.addLine(product, modifiers);
            }

            this.picker.open = false;
        },

        // ---------- customer ----------
        openCustomer() {
            this.customerModal = {
                open: true,
                name: this.customer?.name ?? '',
                whatsapp: this.customer?.whatsapp ?? '',
                error: '',
            };
        },
        saveCustomer() {
            const name = this.customerModal.name.trim();
            const digits = this.customerModal.whatsapp.replace(/\D/g, '');

            if (!name || digits.length < 9) {
                this.customerModal.error = 'Isi nama dan nomor WhatsApp yang valid.';
                return;
            }

            this.customer = { name, whatsapp: this.customerModal.whatsapp.trim() };
            this.customerModal.open = false;
        },
        removeCustomer() {
            this.customer = null;
            this.customerModal.open = false;
        },

        // ---------- pembayaran ----------
        get cashReceived() {
            return parseInt(this.payModal.cashInput || '0', 10);
        },
        get change() {
            return this.cashReceived - this.total;
        },
        get quickAmounts() {
            const steps = [5000, 10000, 50000, 100000];
            const set = new Set([this.total, ...steps.map((s) => Math.ceil(this.total / s) * s)]);
            return [...set].sort((a, b) => a - b).slice(0, 4);
        },

        startCharge() {
            if (this.busy) return;
            if (this.inflight) return this.submit(this.inflight); // kirim ulang request yang SAMA (key sama)
            if (this.cart.length === 0) return;

            if (this.orderType === 'whatsapp_pickup' && !this.customer) {
                this.error = 'Pesanan WA Pickup wajib mengisi customer (nama dan nomor WhatsApp).';
                return;
            }

            this.error = '';
            this.payModal = { open: true, cashInput: '' };
        },
        confirmPay() {
            if (this.busy) return;
            if (this.payment === 'cash' && this.cashReceived < this.total) return;
            this.submit(this.buildBody());
        },
        buildBody() {
            return {
                request_key: this.requestKey,
                hold_id: this.holdId,
                order_type: this.orderType,
                payment_method: this.payment,
                cash_received: this.payment === 'cash' ? this.cashReceived : null,
                note: this.note.trim() || null,
                customer: this.customer,
                items: this.cart.map((l) => ({
                    product_id: l.product_id,
                    quantity: l.qty,
                    modifier_ids: l.modifiers.map((m) => m.id),
                })),
            };
        },
        async submit(body) {
            this.busy = true;
            this.error = '';

            try {
                const res = await fetch(this.checkoutUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify(body),
                });

                const json = await res.json().catch(() => ({}));

                if (res.ok) {
                    this.result = json;
                    this.holdCount = json.open_holds ?? this.holdCount;
                    this.refreshStock();
                    this.resetOrder(); // sukses: cart kosong, key baru
                    return;
                }

                if (res.status >= 500) throw new Error('server error'); // hasil tidak pasti

                // 4xx: ditolak server dengan PASTI, aman dibuat percobaan baru
                this.inflight = null;
                this.requestKey = this.newKey();
                this.payModal.open = false;
                this.error = this.firstError(json) || 'Transaksi ditolak.';
            } catch (e) {
                // Jaringan putus / 5xx: transaksi MUNGKIN sudah tersimpan. Jangan buat key baru.
                this.inflight = body;
                this.payModal.open = false;
                this.error =
                    'Hasil transaksi belum pasti (koneksi bermasalah). Tekan "Cek status / Coba lagi" — aman, tidak akan membuat order ganda.';
            } finally {
                this.busy = false;
            }
        },
        firstError(json) {
            if (json.errors) return Object.values(json.errors)[0][0];
            return json.message;
        },
        abandonAttempt() {
            if (!confirm('Batalkan percobaan ini? Lakukan hanya jika server memang tidak bisa dijangkau.')) return;
            this.inflight = null;
            this.requestKey = this.newKey();
            this.error = '';
        },
        newOrder() {
            this.result = null;
        },

        // ---------- hold order ----------
        async request(method, url, body = null) {
            const res = await fetch(url, {
                method,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: body ? JSON.stringify(body) : undefined,
            });
            const json = await res.json().catch(() => ({}));

            return { res, json };
        },

        holdBody() {
            return {
                order_type: this.orderType,
                note: this.note.trim() || null,
                customer: this.customer,
                items: this.cart.map((l) => ({
                    product_id: l.product_id,
                    quantity: l.qty,
                    modifier_ids: l.modifiers.map((m) => m.id),
                })),
            };
        },

        async hold() {
            if (this.locked || this.cart.length === 0) return;

            this.busy = true;
            this.error = '';

            try {
                const url = this.holdId ? `${this.holdsUrl}/${this.holdId}` : this.holdsUrl;
                const { res, json } = await this.request(this.holdId ? 'PUT' : 'POST', url, this.holdBody());

                if (!res.ok) {
                    if (res.status === 409) {
                        // hold lama sudah tidak aktif: simpan berikutnya akan membuat hold baru
                        this.holdId = null;
                        this.holdNumber = null;
                    }
                    this.error = this.firstError(json) || 'Gagal menyimpan hold order.';
                    return;
                }

                this.holdCount = json.open_count;
                this.toast(`Order disimpan di ${json.hold.number}`);
                this.resetOrder();
            } catch (e) {
                this.error = 'Koneksi bermasalah. Hold order belum tersimpan.';
            } finally {
                this.busy = false;
            }
        },

        async openHolds() {
            this.holdsOpen = true;
            await this.loadHolds();
        },

        async loadHolds() {
            this.holdsLoading = true;
            this.holdsError = '';

            try {
                const { res, json } = await this.request('GET', this.holdsUrl);
                if (!res.ok) throw new Error('load failed');

                this.holds = json.holds;
                this.holdCount = json.holds.length;
            } catch (e) {
                this.holdsError = 'Gagal memuat daftar hold order.';
            } finally {
                this.holdsLoading = false;
            }
        },

        async resume(h) {
            if (this.busy) return;
            if (this.cart.length > 0 && !confirm('Order yang sedang dibuka akan diganti. Lanjutkan?')) return;

            this.busy = true;

            try {
                const { res, json } = await this.request('GET', `${this.holdsUrl}/${h.id}`);

                if (!res.ok) {
                    await this.loadHolds();
                    this.holdsError = this.firstError(json) || 'Hold order tidak bisa dibuka.';
                    return;
                }

                this.resetOrder();
                json.lines.forEach((l) =>
                    this.addLine({ id: l.product_id, name: l.name, price: l.price }, l.modifiers, l.qty),
                );
                this.orderType = json.hold.order_type;
                this.note = json.hold.note ?? '';
                this.customer = json.hold.customer;
                this.holdId = json.hold.id;
                this.holdNumber = json.hold.number;
                this.notice = json.warnings.join(' ');
                this.holdsOpen = false;
            } catch (e) {
                this.holdsError = 'Koneksi bermasalah. Coba lagi.';
            } finally {
                this.busy = false;
            }
        },

        async discardHold(h) {
            if (this.busy || !confirm(`Buang ${h.number}? Isi order akan hilang.`)) return;

            this.busy = true;

            try {
                const { res, json } = await this.request('DELETE', `${this.holdsUrl}/${h.id}`);
                if (!res.ok) throw new Error('discard failed');

                this.holdCount = json.open_count;
                if (this.holdId === h.id) {
                    this.holdId = null;
                    this.holdNumber = null;
                }
                await this.loadHolds();
            } catch (e) {
                this.holdsError = 'Gagal membuang hold order.';
            } finally {
                this.busy = false;
            }
        },

        holdMeta(h) {
            const type = this.typeLabel(h.order_type);
            return `${type} · ${h.item_count} item · ${this.timeAgo(h.created_at)} · ${h.created_by}`;
        },

        timeAgo(iso) {
            const mins = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
            if (mins < 1) return 'baru saja';
            if (mins < 60) return `${mins} menit lalu`;
            return `${Math.floor(mins / 60)} jam lalu`;
        },

        toast(text) {
            this.toastText = text;
            clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => (this.toastText = ''), 3000);
        },
    };
}