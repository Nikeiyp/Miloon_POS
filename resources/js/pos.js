export default function pos(initial) {
    return {
        user: initial.user,
        categories: initial.categories,
        products: initial.products,

        search: '',
        activeCategory: null, // null = semua kategori
        orderType: 'dine_in',
        payment: 'cash',
        note: '',
        editingNote: false,
        cart: [],
        picker: { open: false, product: null, selected: [], editingKey: null },
        now: new Date(),

        init() {
            setInterval(() => (this.now = new Date()), 30000);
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

        // ---------- cart ----------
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
            if (!product.available) return;
            if (product.modifiers.length > 0) return this.openPicker(product);
            this.addLine(product, []);
        },
        addLine(product, modifiers, qty = 1) {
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
        inc(line) {
            line.qty++;
        },
        dec(line) {
            if (line.qty > 1) line.qty--;
            else this.remove(line);
        },
        remove(line) {
            this.cart = this.cart.filter((l) => l.key !== line.key);
        },
        clearCart() {
            if (this.cart.length && confirm('Kosongkan order ini?')) {
                this.cart = [];
                this.note = '';
            }
        },

        // ---------- picker topping ----------
        hasModifiers(line) {
            const p = this.products.find((x) => x.id === line.product_id);
            return !!p && p.modifiers.length > 0;
        },
        editLine(line) {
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

        // ---------- placeholder, dibuat di step berikutnya ----------
        charge() {
            alert('Checkout dibangun di Step 6');
        },
        hold() {
            alert('Hold order dibangun di Step 7');
        },
    };
}