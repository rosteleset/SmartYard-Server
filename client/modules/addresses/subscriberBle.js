({
    submitting: false,

    init: function () {
        moduleLoaded('addresses.subscriberBle', this);
    },

    open: function (subscriberId, caption) {
        if (!AVAIL('subscribers', 'bleKeys', 'GET')) {
            return;
        }

        loadingStart();
        GET('subscribers', 'bleKeys', subscriberId, true).done(result => {
            modalTable({
                caption: escapeHTML(caption),
                dropDownLeft: true,
                title: {
                    caption: i18n('addresses.bleKeys'),
                    button: AVAIL('subscribers', 'bleKey', 'POST') ? {
                        caption: i18n('addresses.generateBleKey'),
                        icon: 'fas fa-dice',
                        click: () => {
                            modules.addresses.subscriberBle.generateKey(subscriberId, caption);
                        },
                    } : false,
                },
                columns: [
                    {
                        title: i18n('addresses.key'),
                        fullWidth: true,
                    },
                ],
                rows: () => {
                    if (!result.keys.length) {
                        return [{
                            cols: [{ data: i18n('addresses.bleKeysEmpty'), class: 'text-muted' }],
                        }];
                    }

                    return result.keys.map((item, index) => ({
                        uid: index,
                        cols: [{
                            data: `<span class="text-monospace text-break" style="white-space: pre-wrap;">${escapeHTML(item.key)}</span>`,
                            fullWidth: true,
                        }],
                        dropDown: AVAIL('subscribers', 'bleKey', 'DELETE') ? {
                            items: [{
                                icon: 'fas fa-trash-alt',
                                title: i18n('addresses.deleteBleKey'),
                                class: 'text-danger',
                                click: () => {
                                    modules.addresses.subscriberBle.deleteKey(subscriberId, item.key, caption);
                                },
                            }],
                        } : false,
                    }));
                },
            });
        }).fail(FAIL).always(loadingDone);
    },

    canGenerateHouseKeys: function () {
        return Boolean(AVAIL('subscribers', 'subscribers', 'GET')
            && AVAIL('subscribers', 'bleKeys', 'GET')
            && AVAIL('subscribers', 'bleKey', 'POST'));
    },

    openHouse: async function (houseId) {
        if (!houseId || this.submitting || !this.canGenerateHouseKeys()) {
            return;
        }

        const page = location.hash;
        const ids = await this.getHouseSubscriberIds(houseId);
        if (!ids || page !== location.hash) return;
        if (!ids.length) return message(i18n('addresses.noSubscribersFound'));

        const missing = [];
        const checked = await this.processHouseKeys(ids, i18n('addresses.bleChecking'), async id => {
            const { keys } = await GET('subscribers', 'bleKeys', id, true);
            if (!Array.isArray(keys)) throw new Error('Invalid BLE key list');
            if (!keys.length) missing.push(id);
        });
        if (!checked) return;

        const title = i18n('addresses.generateHouseBleKeys');
        const house = modules.addresses.houses.meta?.house;
        const caption = house?.houseId == houseId ? house.houseFull : null;
        const address = `<p>${escapeHTML(caption || '#' + houseId)}</p>`;
        const details = this.houseKeyDetails(checked);
        if (checked.stopped) return mAlert(address + details, title);

        const summary = `${address}
            ${i18n('addresses.subscribers')}: <b>${ids.length}</b><br>
            ${i18n('addresses.bleAlreadyIssued')}: <b>${checked.count - missing.length}</b><br>
            ${i18n('addresses.bleToIssue')}: <b>${missing.length}</b>
            ${details}
        `;
        if (!missing.length) return mAlert(summary, title);

        mConfirm(summary, title, i18n('addresses.bleGenerate'), async () => {
            if (this.submitting || !this.canGenerateHouseKeys()) return;
            const issued = await this.processHouseKeys(missing, i18n('addresses.bleGenerating'), async id => {
                const result = await POST('subscribers', 'bleKey', id);
                if (!result?.key) throw new Error('Invalid BLE key response');
            });
            if (issued) {
                const result = `${i18n('addresses.bleIssued')}: <b>${issued.count}</b>`;
                mAlert(`${summary}<br>${result}${this.houseKeyDetails(issued)}`, title);
            }
        });
    },

    getHouseSubscriberIds: async function (houseId) {
        this.submitting = true;
        loadingStart();
        try {
            const result = await QUERY('subscribers', 'subscribers', { by: 'houseId', query: houseId }, true);
            const subscribers = Array.isArray(result?.subscribers) ? result.subscribers : [];
            return [...new Set(subscribers.map(s => Number(s.subscriberId)))]
                .filter(id => Number.isSafeInteger(id) && id > 0);
        } catch (response) {
            FAIL(response);
            return null;
        } finally {
            this.submitting = false;
            loadingDone();
        }
    },

    processHouseKeys: async function (ids, label, action) {
        $('#modalBody').parent().removeClass('modal-sm modal-lg modal-xl modal-xxl');
        const dialog = modal(`
            <div class="modal-body">
                <button class="btn btn-sm btn-default float-right">${i18n('addresses.bleStop')}</button>
                ${label} · <span>0</span> / ${ids.length}
                <progress class="w-100 mt-2" aria-label="${label}" max="${ids.length}" value="0"></progress>
            </div>
        `);
        const progress = dialog.find('progress');
        const counter = dialog.find('span');

        const failed = [];
        let processed = 0;
        let stopped = false;
        let closed = false;
        dialog.find('button').one('click', function () {
            stopped = true;
            this.disabled = true;
        });
        dialog.one('hide.bs.modal', () => {
            closed = true;
        });

        this.submitting = true;
        try {
            for (const id of ids) {
                try {
                    await action(id);
                } catch (response) {
                    failed.push(id);
                    if (!closed && !stopped && [0, 401, 403, 429, 503].includes(response?.status)) {
                        stopped = true;
                        FAIL(response);
                    }
                }
                if (closed) return;
                processed++;
                if (stopped) break;
                counter.text(processed);
                progress.val(processed);
            }
        } finally {
            this.submitting = false;
            if (!closed) dialog.modal('hide');
        }

        return { label, total: ids.length, processed, failed, stopped, count: processed - failed.length };
    },

    houseKeyDetails: function ({ label, total, processed, failed, stopped }) {
        let details = stopped ? `<div>${i18n('addresses.bleStopped', processed, total)}</div>` : '';
        if (failed.length) {
            details += `<details class="text-danger">
                <summary>${i18n('addresses.bleErrors', label, failed.length)}</summary>
                <div class="small overflow-auto" style="max-height: 20vh">#${failed.join(', #')}</div>
            </details>`;
        }
        return details;
    },

    generateKey: function (subscriberId, caption) {
        let ble = modules.addresses.subscriberBle;
        if (!AVAIL('subscribers', 'bleKey', 'POST') || ble.submitting) {
            return;
        }

        ble.submitting = true;
        loadingStart();
        POST('subscribers', 'bleKey', subscriberId).done(() => {
            message(i18n('addresses.bleKeyReady'));
        }).fail(FAIL).always(() => {
            ble.submitting = false;
            loadingDone();
        }).done(() => {
            ble.open(subscriberId, caption);
        });
    },

    deleteKey: function (subscriberId, key, caption) {
        let ble = modules.addresses.subscriberBle;
        if (!AVAIL('subscribers', 'bleKey', 'DELETE') || ble.submitting) {
            return;
        }

        mConfirm(i18n('addresses.confirmDeleteBleKey', escapeHTML(key)), i18n('confirm'), `danger:${i18n('addresses.deleteBleKey')}`, () => {
            if (ble.submitting) {
                return;
            }

            ble.submitting = true;
            loadingStart();
            DELETE('subscribers', 'bleKey', subscriberId, { key: key }).done(() => {
                message(i18n('addresses.keyWasDeleted'));
            }).fail(FAIL).always(() => {
                ble.submitting = false;
                loadingDone();
            }).done(() => {
                ble.open(subscriberId, caption);
            });
        });
    },
}).init();
