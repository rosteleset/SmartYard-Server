({
    init: function () {
        if (AVAIL("addresses", "region", "PUT")) {
            leftSide("fas fa-fw fa-lock", i18n("addresses.domophones"), "?#addresses.domophones", "households");
        }
        moduleLoaded("addresses.domophones", this);
    },

    meta: false,
    startPage: 1,
    filter: "",

    doAddDomophone: function (domophone) {
        loadingStart();
        POST("houses", "domophone", false, domophone).
        fail(FAIL).
        done(() => {
            message(i18n("addresses.domophoneWasAdded"))
            modules.addresses.domophones.route({
                flter: domophone.url
            });
        }).
        fail(modules.addresses.domophones.route);
    },

    doModifyDomophone: function (domophone, params) {
        loadingStart();
        PUT("houses", "domophone", domophone.domophoneId, domophone).
        fail(FAIL).
        done(() => {
            message(i18n("addresses.domophoneWasChanged"))
        }).
        always(() => {
            modules.addresses.domophones.route(params);
        });
    },

    doDeleteDomophone: function (domophoneId) {
        loadingStart();
        DELETE("houses", "domophone", domophoneId).
        fail(FAIL).
        done(() => {
            message(i18n("addresses.domophoneWasDeleted"))
        }).
        always(modules.addresses.domophones.route);
    },

    showDomophoneForm: function (params, domophone = {}) {
        let panel;
        cardForm({
            ...params,
            fields: [...params.fields, {
                id: "bleConfig",
                type: "empty",
                title: false,
                tab: i18n("addresses.ble"),
                validate: () => !panel.find("input:invalid").addClass("is-invalid").length,
            }],
            done: prefix => {
                panel = $("#" + prefix + "bleConfig").addClass("domophone-ble-fields");
                const modelSelect = $("#" + prefix + "model");
                const masterRow = $("#" + prefix + "bleEnabled-container");
                const secondaryTab = masterRow.attr("data-tab-index");
                const bleTab = panel.closest("tr").attr("data-tab-index");
                const tabs = panel.closest(".card").find(".jsform-tab-link");
                const bleTabItem = tabs.filter('[data-tab-index="' + bleTab + '"]').parent();

                const selectModel = () => {
                    const model = modelSelect.val();
                    const fields = this.meta.models[model]?.ble?.fields || {};
                    const saved = model === domophone.model ? domophone.bleConfig : null;
                    const rows = Object.entries(fields).map(([name, field]) =>
                        this.createBleField(prefix, name, field, saved?.[name] ?? field.default)
                    ).filter(Boolean);
                    panel.empty().append(rows);
                    bleTabItem.toggle(rows.length > 0);
                    const tab = rows.length ? bleTab : secondaryTab;
                    masterRow.attr("data-tab-index", tab).toggle(tab === tabs.filter(".text-bold").attr("data-tab-index"));
                };
                modelSelect.on("change", selectModel);
                selectModel();
                panel.on("input change", "input.is-invalid", e => e.target.classList.remove("is-invalid"));
            },
            callback: result => {
                const inputs = panel.find("input").get();
                if (inputs.length) {
                    result.bleConfig = Object.fromEntries(inputs.map(input => [
                        input.name, input.type === "checkbox" ? input.checked : input.valueAsNumber,
                    ]));
                } else {
                    delete result.bleConfig;
                }
                params.callback(result);
            },
        });
    },

    createBleField: function (prefix, name, field, value) {
        const id = prefix + "ble-" + name;
        const title = field.label?.[lang._code] || field.label?.en || name;
        const label = $("<label>", {for: id, text: title});
        const input = $("<input>", {id, name});
        if (field.type === "boolean") {
            input.attr({type: "checkbox", class: "custom-control-input"}).prop("checked", value === true);
            label.addClass("custom-control-label form-check-label");
            return $('<div class="custom-control custom-checkbox mb-2">').append(input, label)[0];
        }
        if (field.type !== "integer") return null;

        const range = field.control === "range";
        const row = $("<div>", {class: range ? "ble-range-field" : "form-group"});
        row.append(label.addClass("font-weight-normal"), input);
        input.attr({type: range ? "range" : "number", min: field.min, max: field.max, step: field.step || 1});
        input.val(Number.isFinite(value) ? value : "");
        if (!range) {
            input.addClass("form-control").prop("required", true);
            if (field.unit) label.text(title + " (" + field.unit + ")");
            if (field.min != null && field.max != null) {
                input.attr("placeholder", field.min + " … " + field.max);
            }
            return row[0];
        }

        input.addClass("custom-range").attr("dir", field.reverse ? "rtl" : null);
        const output = $("<output>", {for: id}).appendTo(row);
        const updateValue = () => {
            const text = field.unit ? input.val() + " " + field.unit : input.val();
            output.text(text);
            input.attr("aria-valuetext", text);
        };
        input.on("input change", updateValue);
        updateValue();
        if (field.endLabels?.length) {
            const labels = $("<div>", {id: id + "-labels", class: "ble-range-labels small text-muted"}).appendTo(row);
            for (const key of field.endLabels) {
                $("<span>").text(i18n("addresses." + key)).appendTo(labels);
            }
            input.attr("aria-describedby", id + "-labels");
        }
        return row[0];
    },

    addDomophone: function () {
        let models = [];
        let servers = [];

        for (let id in modules.addresses.domophones.meta.models) {
            models.push({
                id,
                text: modules.addresses.domophones.meta.models[id].title,
            })
        }

        models.sort((a, b) => {
            if (a.text.toLowerCase() > b.text.toLowerCase()) {
                return 1;
            }
            if (a.text.toLowerCase() < b.text.toLowerCase()) {
                return -1;
            }
            return 0;
        });

        for (let id in modules.addresses.domophones.meta.servers) {
            servers.push({
                id: modules.addresses.domophones.meta.servers[id].ip,
                text: modules.addresses.domophones.meta.servers[id].title,
            })
        }

        for (let i in modules.addresses.domophones.meta.tree) {
            if (modules.addresses.domophones.meta.tree[i].tree[modules.addresses.domophones.meta.tree[i].tree.length - 1] == ".") {
                modules.addresses.domophones.meta.tree[i].tree = modules.addresses.domophones.meta.tree[i].tree.substr(0, modules.addresses.domophones.meta.tree[i].tree.length - 1);
            }
            modules.addresses.domophones.meta.tree[i].id = modules.addresses.domophones.meta.tree[i].tree + ".";
            modules.addresses.domophones.meta.tree[i].text = modules.addresses.domophones.meta.tree[i].name;
        }

        let t = buildTreeFromPaths(modules.addresses.domophones.meta.tree);

        modules.addresses.domophones.showDomophoneForm({
            title: i18n("addresses.addDomophone"),
            footer: true,
            borderless: true,
            topApply: true,
            apply: i18n("add"),
            size: "lg",
            fields: [
                {
                    id: "name",
                    type: "text",
                    title: i18n("addresses.domophoneName"),
                    placeholder: i18n("addresses.domophoneName"),
                    validate: v => {
                        return $.trim(v).length <= 64;
                    },
                    tab: i18n("addresses.primary"),
                },
                {
                    id: "enabled",
                    type: "yesno",
                    title: i18n("addresses.enabled"),
                    value: "1",
                    tab: i18n("addresses.primary"),
                },
                {
                    id: "model",
                    type: "select2",
                    title: i18n("addresses.model"),
                    placeholder: i18n("addresses.model"),
                    options: models,
                    tab: i18n("addresses.primary"),
                },
                {
                    id: "server",
                    type: "select2",
                    title: i18n("addresses.server"),
                    placeholder: i18n("addresses.server"),
                    options: servers,
                    tab: i18n("addresses.primary"),
                },
                {
                    id: "url",
                    type: "text",
                    title: i18n("addresses.url"),
                    placeholder: "http://",
                    validate: v => {
                        try {
                            if (!/^https?:\/\/.+/.test(v)) {
                                throw new Error();
                            }
                            new URL(v);
                            return true;
                        } catch (_) {
                            return false;
                        }
                    },
                    tab: i18n("addresses.primary"),
                },
                {
                    id: "credentials",
                    type: "text",
                    title: i18n("addresses.credentials"),
                    placeholder: i18n("addresses.credentials"),
                    validate: v => {
                        return $.trim(v) !== "";
                    },
                    tab: i18n("addresses.primary"),
                    button: {
                        class: "fas fa-fw fa-magic",
                        hint: i18n("addresses.generatePassword"),
                        click: prefix => {
                            PWGen.initialize();
                            let p = PWGen.generate();
                            $(`#${prefix}credentials`).val(p);
                        },
                    },
                },
                {
                    id: "dtmf",
                    type: "text",
                    title: i18n("addresses.dtmf"),
                    placeholder: i18n("addresses.dtmf"),
                    value: "1",
                    validate: v => {
                        return [ "*", "#", "0", "1", "2", "3", "4", "5", "6", "7", "8", "9" ].indexOf($.trim(v)) >= 0;
                    },
                    tab: i18n("addresses.secondary"),
                },
                {
                    id: "nat",
                    type: "yesno",
                    title: i18n("addresses.nat"),
                    value: "0",
                    tab: i18n("addresses.secondary"),
                },
                {
                    id: "bleEnabled",
                    type: "yesno",
                    title: i18n("addresses.bleEnabled"),
                    value: "0",
                    tab: i18n("addresses.secondary"),
                },
                {
                    id: "video",
                    type: "select",
                    title: i18n("addresses.video"),
                    options: [
                        {
                            id: "inband",
                            text: i18n("addresses.inband"),
                        },
                        {
                            id: "webrtc",
                            text: i18n("addresses.webrtc"),
                        },
                    ],
                    value: "inband",
                    tab: i18n("addresses.secondary"),
                },
                {
                    id: "concierge",
                    type: "text",
                    title: i18n("addresses.concierge"),
                    placeholder: i18n("addresses.concierge"),
                    hint: i18n("addresses.dial"),
                    tab: i18n("addresses.secondary"),
                },
                {
                    id: "sos",
                    type: "text",
                    title: i18n("addresses.sos"),
                    placeholder: i18n("addresses.sos"),
                    hint: i18n("addresses.dial"),
                    tab: i18n("addresses.secondary"),
                },
                {
                    id: "comments",
                    type: "text",
                    title: i18n("addresses.comments"),
                    placeholder: i18n("addresses.comments"),
                    validate: v => {
                        return $.trim(v).length <= 64;
                    },
                    tab: i18n("addresses.secondary"),
                },
                {
                    id: "monitoring",
                    type: "yesno",
                    title: i18n("addresses.monitoring"),
                    placeholder: i18n("addresses.monitoring"),
                    tab: i18n("addresses.primary"),
                },
                {
                    id: "display",
                    type: "area",
                    title: i18n("addresses.display"),
                    placeholder: i18n("addresses.display"),
                    tab: i18n("addresses.primary"),
                },
                {
                    id: "tree",
                    type: "jstree",
                    title: false,
                    tab: i18n("addresses.path"),
                    data: t,
                    search: true,
                },
                {
                    id: "ext",
                    type: "json",
                    title: false,
                    tab: i18n("addresses.ext"),
                    noHover: true,
                },
            ],
            callback: modules.addresses.domophones.doAddDomophone,
        });
    },

    modifyDomophone: function (domophoneId, params) {
        let models = [];
        let servers = [];

        for (let id in modules.addresses.domophones.meta.models) {
            models.push({
                id,
                text: modules.addresses.domophones.meta.models[id].title,
            })
        }

        models.sort((a, b) => {
            if (a.text.toLowerCase() > b.text.toLowerCase()) {
                return 1;
            }
            if (a.text.toLowerCase() < b.text.toLowerCase()) {
                return -1;
            }
            return 0;
        });

        for (let id in modules.addresses.domophones.meta.servers) {
            servers.push({
                id: modules.addresses.domophones.meta.servers[id].ip,
                text: modules.addresses.domophones.meta.servers[id].title,
            })
        }

        let domophone = false;

        for (let i in modules.addresses.domophones.meta.domophones) {
            if (modules.addresses.domophones.meta.domophones[i].domophoneId == domophoneId) {
                domophone = modules.addresses.domophones.meta.domophones[i];
                break;
            }
        }

        for (let i in modules.addresses.domophones.meta.tree) {
            if (modules.addresses.domophones.meta.tree[i].tree[modules.addresses.domophones.meta.tree[i].tree.length - 1] == ".") {
                modules.addresses.domophones.meta.tree[i].tree = modules.addresses.domophones.meta.tree[i].tree.substr(0, modules.addresses.domophones.meta.tree[i].tree.length - 1);
            }
            modules.addresses.domophones.meta.tree[i].id = modules.addresses.domophones.meta.tree[i].tree + ".";
            modules.addresses.domophones.meta.tree[i].text = modules.addresses.domophones.meta.tree[i].name;
            modules.addresses.domophones.meta.tree[i].state = (modules.addresses.domophones.meta.tree[i].id == domophone.tree) ? { selected: true, } : {};
        }

        let t = buildTreeFromPaths(modules.addresses.domophones.meta.tree);

        if (domophone) {
            modules.addresses.domophones.showDomophoneForm({
                title: i18n("addresses.editDomophone"),
                footer: true,
                borderless: true,
                topApply: true,
                apply: i18n("edit"),
                delete: i18n("addresses.deleteDomophone"),
                deleteTab: i18n("addresses.primary"),
                size: "lg",
                fields: [
                    {
                        id: "domophoneId",
                        type: "text",
                        title: i18n("addresses.domophoneId"),
                        value: domophoneId,
                        readonly: true,
                        hint: 100000 + parseInt(domophoneId),
                        tab: i18n("addresses.primary"),
                    },
                    {
                        id: "name",
                        type: "text",
                        title: i18n("addresses.domophoneName"),
                        placeholder: i18n("addresses.domophoneName"),
                        value: domophone.name,
                        validate: v => {
                            return $.trim(v).length <= 64;
                        },
                        tab: i18n("addresses.primary"),
                    },
                    {
                        id: "enabled",
                        type: "yesno",
                        title: i18n("addresses.enabled"),
                        value: domophone.enabled,
                        tab: i18n("addresses.primary"),
                    },
                    {
                        id: "model",
                        type: "select2",
                        title: i18n("addresses.model"),
                        placeholder: i18n("addresses.model"),
                        options: models,
                        value: domophone.model,
                        tab: i18n("addresses.primary"),
                    },
                    {
                        id: "server",
                        type: "select2",
                        title: i18n("addresses.server"),
                        placeholder: i18n("addresses.server"),
                        options: servers,
                        value: domophone.server,
                        tab: i18n("addresses.primary"),
                    },
                    {
                        id: "url",
                        type: "text",
                        title: i18n("addresses.url"),
                        placeholder: "http://",
                        value: domophone.url,
                        validate: v => {
                            try {
                                if (!/^https?:\/\/.+/.test(v)) {
                                    throw new Error();
                                }
                                new URL(v);
                                return true;
                            } catch (_) {
                                return false;
                            }
                        },
                        tab: i18n("addresses.primary"),
                    },
                    {
                        id: "credentials",
                        type: "text",
                        title: i18n("addresses.credentials"),
                        placeholder: i18n("addresses.credentials"),
                        value: domophone.credentials,
                        validate: v => {
                            return $.trim(v) !== "";
                        },
                        tab: i18n("addresses.primary"),
                    },
                    {
                        id: "dtmf",
                        type: "text",
                        title: i18n("addresses.dtmf"),
                        placeholder: i18n("addresses.dtmf"),
                        value: domophone.dtmf,
                        validate: v => {
                            return [ "*", "#", "0", "1", "2", "3", "4", "5", "6", "7", "8", "9" ].indexOf($.trim(v)) >= 0;
                        },
                        tab: i18n("addresses.secondary"),
                    },
                    {
                        id: "firstTime",
                        type: "yesno",
                        title: i18n("addresses.firstTime"),
                        value: domophone.firstTime,
                        tab: i18n("addresses.secondary"),
                    },
                    {
                        id: "nat",
                        type: "yesno",
                        title: i18n("addresses.nat"),
                        value: domophone.nat,
                        tab: i18n("addresses.secondary"),
                    },
                    {
                        id: "bleEnabled",
                        type: "yesno",
                        title: i18n("addresses.bleEnabled"),
                        value: domophone.bleEnabled,
                        tab: i18n("addresses.secondary"),
                    },
                    {
                        id: "video",
                        type: "select",
                        title: i18n("addresses.video"),
                        options: [
                            {
                                id: "inband",
                                text: i18n("addresses.inband"),
                            },
                            {
                                id: "webrtc",
                                text: i18n("addresses.webrtc"),
                            },
                        ],
                        value: domophone.video,
                        tab: i18n("addresses.secondary"),
                    },
                    {
                        id: "concierge",
                        type: "text",
                        title: i18n("addresses.concierge"),
                        placeholder: i18n("addresses.concierge"),
                        hint: i18n("addresses.dial"),
                        value: domophone.concierge,
                        tab: i18n("addresses.secondary"),
                    },
                    {
                        id: "sos",
                        type: "text",
                        title: i18n("addresses.sos"),
                        placeholder: i18n("addresses.sos"),
                        hint: i18n("addresses.dial"),
                        value: domophone.sos,
                        tab: i18n("addresses.secondary"),
                    },
                    {
                        id: "locksAreOpen",
                        type: "yesno",
                        title: i18n("addresses.locksAreOpen"),
                        value: domophone.locksAreOpen,
                        tab: i18n("addresses.secondary"),
                    },
                    {
                        id: "comments",
                        type: "text",
                        title: i18n("addresses.comments"),
                        placeholder: i18n("addresses.comments"),
                        value: domophone.comments,
                        validate: v => {
                            return $.trim(v).length <= 64;
                        },
                        tab: i18n("addresses.secondary"),
                    },
                    {
                        id: "display",
                        type: "area",
                        title: i18n("addresses.display"),
                        placeholder: i18n("addresses.displayPlaceholder"),
                        value: domophone.display,
                        tab: i18n("addresses.primary"),
                    },
                    {
                        id: "monitoring",
                        type: "yesno",
                        title: i18n("addresses.monitoring"),
                        placeholder: i18n("addresses.monitoring"),
                        tab: i18n("addresses.secondary"),
                        value: domophone.monitoring,
                    },
                    {
                        id: "tree",
                        type: "jstree",
                        title: false,
                        tab: i18n("addresses.path"),
                        data: t,
                        value: domophone.tree,
                        search: true,
                    },
                    {
                        id: "ext",
                        type: "json",
                        title: false,
                        tab: i18n("addresses.ext"),
                        value: domophone.ext,
                        noHover: true,
                    },
                ],
                callback: result => {
                    if (result.delete === "yes") {
                        modules.addresses.domophones.deleteDomophone(domophoneId);
                    } else {
                        modules.addresses.domophones.doModifyDomophone(result, params);
                    }
                },
            }, domophone);
        } else {
            error(i18n("addresses.domophoneNotFound"));
        }
    },

    deleteDomophone: function (domophoneId) {
        mConfirm(i18n("addresses.confirmDeleteDomophone", domophoneId), i18n("confirm"), `danger:${i18n("addresses.deleteDomophone")}`, () => {
            modules.addresses.domophones.doDeleteDomophone(domophoneId);
        });
    },

    route: function (params) {
        $("#altForm").hide();

        document.title = i18n("windowTitle") + " :: " + i18n("addresses.domophones");

        if (params.filter && typeof params.filter !== "function") {
            lStore("domophones.filter", params.filter);
            modules.addresses.domophones.filter = params.filter;
        } else {
            modules.addresses.domophones.filter = lStore("domophones.filter");
        }

        QUERY("houses", "domophones", { by: (params.tree ? "tree" : false), query: (params.tree ? params.tree : false) }, true).
        done(response => {
            modules.addresses.domophones.meta = response.domophones;

            if (response.domophones.tree != "unavailable") {
                modules.addresses.treePath(response.domophones.tree, params.tree, params.id);
            } else {
                subTop();
            }

            cardTable({
                target: "#mainForm",
                title: {
                    caption: i18n("addresses.domophones"),
                    button: {
                        caption: i18n("addresses.addDomophone"),
                        click: modules.addresses.domophones.addDomophone,
                    },
                    filter: modules.addresses.domophones.filter ? modules.addresses.domophones.filter : true,
                    filterChange: f => {
                        lStore("domophones.filter", f);
                        modules.addresses.domophones.filter = f;
                    },
                },
                edit: id => {
                    modules.addresses.domophones.modifyDomophone(id, params);
                },
                startPage: modules.addresses.domophones.startPage,
                pageChange: p => {
                    modules.addresses.domophones.startPage = p;
                },
                columns: [
                    {
                        title: i18n("addresses.domophoneIdList"),
                    },
                    {
                        title: i18n("addresses.status"),
                    },
                    {
                        title: i18n("addresses.url"),
                    },
                    {
                        title: i18n("addresses.model"),
                    },
                    {
                        title: i18n("addresses.domophoneName"),
                    },
                    {
                        title: i18n("addresses.comments"),
                        fullWidth: true,
                    },
                ],
                rows: () => {
                    let rows = [];

                    for (let i in modules.addresses.domophones.meta.domophones) {
                        if (!params.id || params.id == modules.addresses.domophones.meta.domophones[i].domophoneId) {
                            rows.push({
                                uid: modules.addresses.domophones.meta.domophones[i].domophoneId,
                                cols: [
                                    {
                                        data: modules.addresses.domophones.meta.domophones[i].domophoneId,
                                    },
                                    {
                                        class: "text-center",
                                        data: (modules.addresses.domophones.meta.domophones[i].enabled && modules.addresses.domophones.meta.domophones[i].monitoring)
                                            ? modules.addresses.handleDeviceStatus(
                                                modules.addresses.domophones.meta.domophones[i].status
                                                    ? modules.addresses.domophones.meta.domophones[i].status.status : i18n("addresses.unknown"))
                                            : modules.addresses.handleDeviceStatus(i18n("addresses.disabled")),
                                        nowrap: true,
                                    },
                                    {
                                        data: modules.addresses.domophones.meta.domophones[i].url,
                                        nowrap: true,
                                    },
                                    {
                                        data: modules.addresses.domophones.meta.models[modules.addresses.domophones.meta.domophones[i].model]?.title ?? "&nbsp;",
                                        nowrap: true,
                                    },
                                    {
                                        data: modules.addresses.domophones.meta.domophones[i].name ? modules.addresses.domophones.meta.domophones[i].name : "",
                                        nowrap: true,
                                    },
                                    {
                                        data: modules.addresses.domophones.meta.domophones[i].comments ? modules.addresses.domophones.meta.domophones[i].comments : "",
                                        nowrap: true,
                                    },
                                ],
                            });
                        }
                    }

                    return rows;
                },
            }).show();
        }).
        fail(FAIL).
        always(loadingDone);
    },
}).init();
