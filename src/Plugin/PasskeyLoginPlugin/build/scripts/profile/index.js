(function() {
(() => {
  var __create = Object.create;
  var __defProp = Object.defineProperty;
  var __getOwnPropDesc = Object.getOwnPropertyDescriptor;
  var __getOwnPropNames = Object.getOwnPropertyNames;
  var __getProtoOf = Object.getPrototypeOf;
  var __hasOwnProp = Object.prototype.hasOwnProperty;
  var __commonJS = (cb, mod) => function __require() {
    return mod || (0, cb[__getOwnPropNames(cb)[0]])((mod = { exports: {} }).exports, mod), mod.exports;
  };
  var __copyProps = (to, from, except, desc) => {
    if (from && typeof from === "object" || typeof from === "function") {
      for (let key of __getOwnPropNames(from))
        if (!__hasOwnProp.call(to, key) && key !== except)
          __defProp(to, key, { get: () => from[key], enumerable: !(desc = __getOwnPropDesc(from, key)) || desc.enumerable });
    }
    return to;
  };
  var __toESM = (mod, isNodeMode, target) => (target = mod != null ? __create(__getProtoOf(mod)) : {}, __copyProps(
    // If the importer is in node compatibility mode or this is not an ESM
    // file that has been converted to a CommonJS file using a Babel-
    // compatible transform (i.e. "__esModule" has not been set), then set
    // "default" to the CommonJS "module.exports" for node compatibility.
    isNodeMode || !mod || !mod.__esModule ? __defProp(target, "default", { value: mod, enumerable: true }) : target,
    mod
  ));

  // package-external:@wordpress/element
  var require_element = __commonJS({
    "package-external:@wordpress/element"(exports, module) {
      module.exports = window.wp.element;
    }
  });

  // package-external:@wordpress/components
  var require_components = __commonJS({
    "package-external:@wordpress/components"(exports, module) {
      module.exports = window.wp.components;
    }
  });

  // package-external:@wordpress/i18n
  var require_i18n = __commonJS({
    "package-external:@wordpress/i18n"(exports, module) {
      module.exports = window.wp.i18n;
    }
  });

  // package-external:@wordpress/api-fetch
  var require_api_fetch = __commonJS({
    "package-external:@wordpress/api-fetch"(exports, module) {
      module.exports = window.wp.apiFetch;
    }
  });

  // packages/profile/src/index.jsx
  var import_element2 = __toESM(require_element());

  // packages/profile/src/App.jsx
  var import_element = __toESM(require_element());
  var import_components = __toESM(require_components());
  var import_i18n = __toESM(require_i18n());
  var import_api_fetch = __toESM(require_api_fetch());
  function b64urlEncode(buffer) {
    const bytes = new Uint8Array(buffer);
    let str = "";
    for (let i = 0; i < bytes.length; i++) {
      str += String.fromCharCode(bytes[i]);
    }
    return btoa(str).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
  }
  function b64urlDecode(str) {
    let s = str.replace(/-/g, "+").replace(/_/g, "/");
    while (s.length % 4) {
      s += "=";
    }
    const binary = atob(s);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) {
      bytes[i] = binary.charCodeAt(i);
    }
    return bytes.buffer;
  }
  function formatDate(dateStr) {
    if (!dateStr) {
      return "\u2014";
    }
    try {
      return new Date(dateStr).toLocaleDateString(void 0, {
        year: "numeric",
        month: "short",
        day: "numeric"
      });
    } catch {
      return dateStr;
    }
  }
  function App() {
    const [credentials, setCredentials] = (0, import_element.useState)([]);
    const [loading, setLoading] = (0, import_element.useState)(true);
    const [notice, setNotice] = (0, import_element.useState)(null);
    const [registering, setRegistering] = (0, import_element.useState)(false);
    const [editingCred, setEditingCred] = (0, import_element.useState)(null);
    const [editName, setEditName] = (0, import_element.useState)("");
    const [deletingId, setDeletingId] = (0, import_element.useState)(null);
    const fetchCredentials = (0, import_element.useCallback)(() => {
      setLoading(true);
      (0, import_api_fetch.default)({ path: "/wppack/v1/passkey/credentials" }).then((data) => {
        setCredentials(Array.isArray(data) ? data : []);
        setLoading(false);
      }).catch(() => {
        setNotice({ type: "error", message: (0, import_i18n.__)("Failed to load passkeys.", "wppack-passkey-login") });
        setLoading(false);
      });
    }, []);
    (0, import_element.useEffect)(() => {
      fetchCredentials();
    }, [fetchCredentials]);
    const handleRegister = async () => {
      setRegistering(true);
      setNotice(null);
      try {
        const options = await (0, import_api_fetch.default)({
          path: "/wppack/v1/passkey/register/options",
          method: "POST"
        });
        const publicKey = {
          ...options,
          challenge: b64urlDecode(options.challenge),
          user: {
            ...options.user,
            id: b64urlDecode(options.user.id)
          }
        };
        if (options.excludeCredentials) {
          publicKey.excludeCredentials = options.excludeCredentials.map((c) => ({
            ...c,
            id: b64urlDecode(c.id)
          }));
        }
        const credential = await navigator.credentials.create({ publicKey });
        const attestation = {
          id: credential.id,
          rawId: b64urlEncode(credential.rawId),
          type: credential.type,
          challengeKey: options.challengeKey,
          response: {
            attestationObject: b64urlEncode(credential.response.attestationObject),
            clientDataJSON: b64urlEncode(credential.response.clientDataJSON)
          }
        };
        if (credential.response.getTransports) {
          attestation.response.transports = credential.response.getTransports();
        }
        await (0, import_api_fetch.default)({
          path: "/wppack/v1/passkey/register/verify",
          method: "POST",
          data: attestation
        });
        setNotice({ type: "success", message: (0, import_i18n.__)("Passkey registered successfully.", "wppack-passkey-login") });
        fetchCredentials();
      } catch (err) {
        const msg = err.name === "NotAllowedError" ? (0, import_i18n.__)("Registration was cancelled.", "wppack-passkey-login") : (0, import_i18n.__)("Failed to register passkey.", "wppack-passkey-login");
        setNotice({ type: "error", message: msg });
      } finally {
        setRegistering(false);
      }
    };
    const handleRename = () => {
      if (!editingCred) {
        return;
      }
      (0, import_api_fetch.default)({
        path: `/wppack/v1/passkey/credentials/${editingCred.id}`,
        method: "PUT",
        data: { deviceName: editName }
      }).then(() => {
        setEditingCred(null);
        setEditName("");
        fetchCredentials();
      }).catch(() => {
        setNotice({ type: "error", message: (0, import_i18n.__)("Failed to rename passkey.", "wppack-passkey-login") });
      });
    };
    const handleDelete = (id) => {
      setDeletingId(null);
      (0, import_api_fetch.default)({
        path: `/wppack/v1/passkey/credentials/${id}`,
        method: "DELETE"
      }).then(() => {
        setNotice({ type: "success", message: (0, import_i18n.__)("Passkey deleted.", "wppack-passkey-login") });
        fetchCredentials();
      }).catch(() => {
        setNotice({ type: "error", message: (0, import_i18n.__)("Failed to delete passkey.", "wppack-passkey-login") });
      });
    };
    if (loading) {
      return /* @__PURE__ */ React.createElement("div", { className: "wpp-passkey-profile-loading" }, /* @__PURE__ */ React.createElement(import_components.Spinner, null));
    }
    return /* @__PURE__ */ React.createElement("div", { className: "wpp-passkey-profile" }, notice && /* @__PURE__ */ React.createElement(import_components.Notice, { status: notice.type, isDismissible: true, onDismiss: () => setNotice(null) }, notice.message), credentials.length > 0 && /* @__PURE__ */ React.createElement("table", { className: "wp-list-table widefat fixed striped table-view-list" }, /* @__PURE__ */ React.createElement("thead", null, /* @__PURE__ */ React.createElement("tr", null, /* @__PURE__ */ React.createElement("th", { className: "manage-column column-name column-primary" }, (0, import_i18n.__)("Name", "wppack-passkey-login")), /* @__PURE__ */ React.createElement("th", { className: "manage-column column-type" }, (0, import_i18n.__)("Type", "wppack-passkey-login")), /* @__PURE__ */ React.createElement("th", { className: "manage-column column-created" }, (0, import_i18n.__)("Registered", "wppack-passkey-login")), /* @__PURE__ */ React.createElement("th", { className: "manage-column column-last_used" }, (0, import_i18n.__)("Last Used", "wppack-passkey-login")), /* @__PURE__ */ React.createElement("th", { className: "manage-column column-revoke" }, (0, import_i18n.__)("Actions", "wppack-passkey-login")))), /* @__PURE__ */ React.createElement("tbody", null, credentials.map((cred) => /* @__PURE__ */ React.createElement("tr", { key: cred.id }, /* @__PURE__ */ React.createElement("td", { className: "name column-name has-row-actions column-primary", "data-colname": (0, import_i18n.__)("Name", "wppack-passkey-login") }, cred.deviceName || (0, import_i18n.__)("Unnamed", "wppack-passkey-login"), /* @__PURE__ */ React.createElement("div", { className: "row-actions" }, /* @__PURE__ */ React.createElement("span", { className: "edit" }, /* @__PURE__ */ React.createElement(
      "a",
      {
        href: "#",
        onClick: (e) => {
          e.preventDefault();
          setEditingCred(cred);
          setEditName(cred.deviceName || "");
        }
      },
      (0, import_i18n.__)("Edit", "wppack-passkey-login")
    ))), /* @__PURE__ */ React.createElement(
      "button",
      {
        type: "button",
        className: "toggle-row",
        onClick: (e) => {
          e.currentTarget.closest("tr").classList.toggle("is-expanded");
        }
      },
      /* @__PURE__ */ React.createElement("span", { className: "screen-reader-text" }, (0, import_i18n.__)("Show more details", "wppack-passkey-login"))
    )), /* @__PURE__ */ React.createElement("td", { className: "type column-type", "data-colname": (0, import_i18n.__)("Type", "wppack-passkey-login") }, cred.backupEligible ? (0, import_i18n.__)("Synced", "wppack-passkey-login") : (0, import_i18n.__)("Device-bound", "wppack-passkey-login")), /* @__PURE__ */ React.createElement("td", { className: "created column-created", "data-colname": (0, import_i18n.__)("Registered", "wppack-passkey-login") }, formatDate(cred.createdAt)), /* @__PURE__ */ React.createElement("td", { className: "last_used column-last_used", "data-colname": (0, import_i18n.__)("Last Used", "wppack-passkey-login") }, formatDate(cred.lastUsedAt)), /* @__PURE__ */ React.createElement("td", { className: "revoke column-revoke", "data-colname": (0, import_i18n.__)("Actions", "wppack-passkey-login") }, /* @__PURE__ */ React.createElement(
      "button",
      {
        type: "button",
        className: "button delete",
        "aria-label": `${(0, import_i18n.__)("Revoke", "wppack-passkey-login")} "${cred.deviceName || (0, import_i18n.__)("Unnamed", "wppack-passkey-login")}"`,
        onClick: () => setDeletingId(cred.id)
      },
      (0, import_i18n.__)("Revoke", "wppack-passkey-login")
    )))))), credentials.length === 0 && /* @__PURE__ */ React.createElement("p", { className: "wpp-passkey-empty" }, (0, import_i18n.__)("No passkeys registered yet. Add one to enable passwordless login.", "wppack-passkey-login")), /* @__PURE__ */ React.createElement("div", { className: "wpp-passkey-profile-actions" }, /* @__PURE__ */ React.createElement(
      "button",
      {
        type: "button",
        className: "button button-secondary",
        onClick: handleRegister,
        disabled: registering || credentials.length >= (window.wppPasskeyProfile?.maxCredentials || 3)
      },
      registering ? (0, import_i18n.__)("Registering\u2026", "wppack-passkey-login") : (0, import_i18n.__)("Add Passkey", "wppack-passkey-login")
    )), editingCred && /* @__PURE__ */ React.createElement(
      import_components.Modal,
      {
        title: (0, import_i18n.__)("Edit Passkey Name", "wppack-passkey-login"),
        onRequestClose: () => setEditingCred(null),
        size: "small"
      },
      /* @__PURE__ */ React.createElement(
        import_components.TextControl,
        {
          label: (0, import_i18n.__)("Name", "wppack-passkey-login"),
          value: editName,
          onChange: setEditName,
          __nextHasNoMarginBottom: true
        }
      ),
      /* @__PURE__ */ React.createElement("div", { className: "wpp-passkey-modal-actions" }, /* @__PURE__ */ React.createElement(
        import_components.Button,
        {
          variant: "primary",
          onClick: handleRename
        },
        (0, import_i18n.__)("Save", "wppack-passkey-login")
      ), /* @__PURE__ */ React.createElement(
        import_components.Button,
        {
          variant: "tertiary",
          onClick: () => setEditingCred(null)
        },
        (0, import_i18n.__)("Cancel", "wppack-passkey-login")
      ))
    ), deletingId && /* @__PURE__ */ React.createElement(
      import_components.Modal,
      {
        title: (0, import_i18n.__)("Delete Passkey", "wppack-passkey-login"),
        onRequestClose: () => setDeletingId(null),
        size: "small"
      },
      /* @__PURE__ */ React.createElement("p", null, (0, import_i18n.__)("Are you sure you want to delete this passkey? This action cannot be undone.", "wppack-passkey-login")),
      /* @__PURE__ */ React.createElement("div", { className: "wpp-passkey-modal-actions" }, /* @__PURE__ */ React.createElement(
        import_components.Button,
        {
          variant: "primary",
          isDestructive: true,
          onClick: () => handleDelete(deletingId)
        },
        (0, import_i18n.__)("Delete", "wppack-passkey-login")
      ), /* @__PURE__ */ React.createElement(
        import_components.Button,
        {
          variant: "tertiary",
          onClick: () => setDeletingId(null)
        },
        (0, import_i18n.__)("Cancel", "wppack-passkey-login")
      ))
    ));
  }

  // packages/profile/src/index.jsx
  var wrapper = document.getElementById("wppack-passkey-profile-wrapper");
  if (wrapper) {
    const form = document.getElementById("your-profile");
    if (form && form.parentNode) {
      form.parentNode.insertBefore(wrapper, form.nextSibling);
    }
    wrapper.style.display = "";
    const container = document.getElementById("wppack-passkey-profile");
    if (container) {
      const root = (0, import_element2.createRoot)(container);
      root.render(/* @__PURE__ */ React.createElement(App, null));
    }
  }
})();
})();
//# sourceMappingURL=index.js.map
