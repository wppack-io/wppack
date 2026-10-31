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

// package-external:@wordpress/i18n
var require_i18n = __commonJS({
  "package-external:@wordpress/i18n"(exports, module) {
    module.exports = window.wp.i18n;
  }
});

// vendor-external:react
var require_react = __commonJS({
  "vendor-external:react"(exports, module) {
    module.exports = window.React;
  }
});

// vendor-external:react/jsx-runtime
var require_jsx_runtime = __commonJS({
  "vendor-external:react/jsx-runtime"(exports, module) {
    module.exports = window.ReactJSXRuntime;
  }
});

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

// package-external:@wordpress/api-fetch
var require_api_fetch = __commonJS({
  "package-external:@wordpress/api-fetch"(exports, module) {
    module.exports = window.wp.apiFetch;
  }
});

// node_modules/@base-ui/react/internals/useRenderElement.mjs
var React5 = __toESM(require_react(), 1);

// node_modules/@base-ui/utils/useRefWithInit.mjs
var React2 = __toESM(require_react(), 1);
var UNINITIALIZED = {};
function useRefWithInit(init, initArg) {
  const ref = React2.useRef(UNINITIALIZED);
  if (ref.current === UNINITIALIZED) {
    ref.current = init(initArg);
  }
  return ref;
}

// node_modules/@base-ui/utils/useMergedRefs.mjs
function useMergedRefs(a, b, c, d) {
  const forkRef = useRefWithInit(createForkRef).current;
  if (didChange(forkRef, a, b, c, d)) {
    update(forkRef, [a, b, c, d]);
  }
  return forkRef.callback;
}
function useMergedRefsN(refs) {
  const forkRef = useRefWithInit(createForkRef).current;
  if (didChangeN(forkRef, refs)) {
    update(forkRef, refs);
  }
  return forkRef.callback;
}
function createForkRef() {
  return {
    callback: null,
    cleanup: null,
    refs: []
  };
}
function didChange(forkRef, a, b, c, d) {
  return forkRef.refs[0] !== a || forkRef.refs[1] !== b || forkRef.refs[2] !== c || forkRef.refs[3] !== d;
}
function didChangeN(forkRef, newRefs) {
  return forkRef.refs.length !== newRefs.length || forkRef.refs.some((ref, index) => ref !== newRefs[index]);
}
function update(forkRef, refs) {
  forkRef.refs = refs;
  if (refs.every((ref) => ref == null)) {
    forkRef.callback = null;
    return;
  }
  forkRef.callback = (instance) => {
    if (forkRef.cleanup) {
      forkRef.cleanup();
      forkRef.cleanup = null;
    }
    if (instance != null) {
      const cleanupCallbacks = Array(refs.length).fill(null);
      for (let i = 0; i < refs.length; i += 1) {
        const ref = refs[i];
        if (ref == null) {
          continue;
        }
        switch (typeof ref) {
          case "function": {
            const refCleanup = ref(instance);
            if (typeof refCleanup === "function") {
              cleanupCallbacks[i] = refCleanup;
            }
            break;
          }
          case "object": {
            ref.current = instance;
            break;
          }
          default:
        }
      }
      forkRef.cleanup = () => {
        for (let i = 0; i < refs.length; i += 1) {
          const ref = refs[i];
          if (ref == null) {
            continue;
          }
          switch (typeof ref) {
            case "function": {
              const cleanupCallback = cleanupCallbacks[i];
              if (typeof cleanupCallback === "function") {
                cleanupCallback();
              } else {
                void ref(null);
              }
              break;
            }
            case "object": {
              ref.current = null;
              break;
            }
            default:
          }
        }
      };
    }
  };
}

// node_modules/@base-ui/utils/getReactElementRef.mjs
var React4 = __toESM(require_react(), 1);

// node_modules/@base-ui/utils/reactVersion.mjs
var React3 = __toESM(require_react(), 1);
var majorVersion = parseInt(React3.version, 10);
function isReactVersionAtLeast(reactVersionToCheck) {
  return majorVersion >= reactVersionToCheck;
}

// node_modules/@base-ui/utils/getReactElementRef.mjs
function getReactElementRef(element) {
  if (!/* @__PURE__ */ React4.isValidElement(element)) {
    return null;
  }
  const reactElement = element;
  const propsWithRef = reactElement.props;
  return (isReactVersionAtLeast(19) ? propsWithRef?.ref : reactElement.ref) ?? null;
}

// node_modules/@base-ui/utils/mergeObjects.mjs
function mergeObjects(a, b) {
  if (a && !b) {
    return a;
  }
  if (!a && b) {
    return b;
  }
  if (a || b) {
    return {
      ...a,
      ...b
    };
  }
  return void 0;
}

// node_modules/@base-ui/utils/createLogOnce.mjs
var loggedMessages;
if (true) {
  loggedMessages = /* @__PURE__ */ new Set();
}
function createLogOnce(severity, prefix) {
  return function logOnce(...messages) {
    if (true) {
      const message = messages.join(" ");
      const output = prefix ? `${prefix}: ${message}` : message;
      const key = `${severity}:${output}`;
      if (!loggedMessages.has(key)) {
        loggedMessages.add(key);
        if (severity === "warn") {
          console.warn(output);
        } else {
          console.error(output);
        }
      }
    }
  };
}

// node_modules/@base-ui/utils/warn.mjs
var warn = createLogOnce("warn", "Base UI");

// node_modules/@base-ui/utils/empty.mjs
var EMPTY_ARRAY = Object.freeze([]);
var EMPTY_OBJECT = Object.freeze({});

// node_modules/@base-ui/react/internals/getStateAttributesProps.mjs
function getStateAttributesProps(state, customMapping) {
  const props = {};
  for (const key in state) {
    const value = state[key];
    if (customMapping?.hasOwnProperty(key)) {
      const customProps = customMapping[key](value);
      if (customProps != null) {
        Object.assign(props, customProps);
      }
      continue;
    }
    if (value === true) {
      props[`data-${key.toLowerCase()}`] = "";
    } else if (value) {
      props[`data-${key.toLowerCase()}`] = value.toString();
    }
  }
  return props;
}

// node_modules/@base-ui/react/utils/resolveClassName.mjs
function resolveClassName(className, state) {
  return typeof className === "function" ? className(state) : className;
}

// node_modules/@base-ui/react/utils/resolveStyle.mjs
function resolveStyle(style, state) {
  return typeof style === "function" ? style(state) : style;
}

// node_modules/@base-ui/react/merge-props/mergeProps.mjs
var EMPTY_PROPS = {};
function mergeProps(a, b, c, d, e) {
  if (!c && !d && !e && !a) {
    return createInitialMergedProps(b);
  }
  let merged = createInitialMergedProps(a);
  if (b) {
    merged = mergeInto(merged, b);
  }
  if (c) {
    merged = mergeInto(merged, c);
  }
  if (d) {
    merged = mergeInto(merged, d);
  }
  if (e) {
    merged = mergeInto(merged, e);
  }
  return merged;
}
function mergePropsN(props) {
  if (props.length === 0) {
    return EMPTY_PROPS;
  }
  if (props.length === 1) {
    return createInitialMergedProps(props[0]);
  }
  let merged = createInitialMergedProps(props[0]);
  for (let i = 1; i < props.length; i += 1) {
    merged = mergeInto(merged, props[i]);
  }
  return merged;
}
function createInitialMergedProps(inputProps) {
  if (isPropsGetter(inputProps)) {
    return {
      ...inputProps(EMPTY_PROPS)
    };
  }
  return copyInitialProps(inputProps);
}
function mergeInto(merged, inputProps) {
  if (isPropsGetter(inputProps)) {
    return inputProps(merged);
  }
  return mutablyMergeInto(merged, inputProps);
}
function copyInitialProps(inputProps) {
  const copiedProps = {
    ...inputProps
  };
  for (const propName in copiedProps) {
    const propValue = copiedProps[propName];
    if (isEventHandler(propName, propValue)) {
      copiedProps[propName] = wrapEventHandler(propValue);
    }
  }
  return copiedProps;
}
function mutablyMergeInto(mergedProps, externalProps) {
  if (!externalProps) {
    return mergedProps;
  }
  for (const propName in externalProps) {
    const externalPropValue = externalProps[propName];
    switch (propName) {
      case "style": {
        mergedProps[propName] = mergeObjects(mergedProps.style, externalPropValue);
        break;
      }
      case "className": {
        mergedProps[propName] = mergeClassNames(mergedProps.className, externalPropValue);
        break;
      }
      default: {
        if (isEventHandler(propName, externalPropValue)) {
          mergedProps[propName] = mergeEventHandlers(mergedProps[propName], externalPropValue);
        } else {
          mergedProps[propName] = externalPropValue;
        }
      }
    }
  }
  return mergedProps;
}
function isEventHandler(key, value) {
  const code0 = key.charCodeAt(0);
  const code1 = key.charCodeAt(1);
  const code2 = key.charCodeAt(2);
  return code0 === 111 && code1 === 110 && code2 >= 65 && code2 <= 90 && (typeof value === "function" || typeof value === "undefined");
}
function isPropsGetter(inputProps) {
  return typeof inputProps === "function";
}
function mergeEventHandlers(ourHandler, theirHandler) {
  if (!theirHandler) {
    return ourHandler;
  }
  if (!ourHandler) {
    return wrapEventHandler(theirHandler);
  }
  return (...args) => {
    const event = args[0];
    if (isSyntheticEvent(event)) {
      const baseUIEvent = event;
      makeEventPreventable(baseUIEvent);
      const result2 = theirHandler(...args);
      if (!baseUIEvent.baseUIHandlerPrevented) {
        ourHandler?.(...args);
      }
      return result2;
    }
    const result = theirHandler(...args);
    ourHandler?.(...args);
    return result;
  };
}
function wrapEventHandler(handler) {
  if (!handler) {
    return handler;
  }
  return (...args) => {
    const event = args[0];
    if (isSyntheticEvent(event)) {
      makeEventPreventable(event);
    }
    return handler(...args);
  };
}
function makeEventPreventable(event) {
  event.preventBaseUIHandler = () => {
    event.baseUIHandlerPrevented = true;
  };
  return event;
}
function mergeClassNames(ourClassName, theirClassName) {
  if (theirClassName) {
    if (ourClassName) {
      return theirClassName + " " + ourClassName;
    }
    return theirClassName;
  }
  return ourClassName;
}
function isSyntheticEvent(event) {
  return event != null && typeof event === "object" && "nativeEvent" in event;
}

// node_modules/@base-ui/react/internals/useRenderElement.mjs
var import_react = __toESM(require_react(), 1);
function useRenderElement(element, componentProps, params = {}) {
  let renderProp = componentProps.render;
  if (params.enabled !== false) {
    renderProp = unwrapLazyRenderProp(renderProp);
  }
  const outProps = useRenderElementProps(componentProps, params, renderProp);
  if (params.enabled === false) {
    return null;
  }
  const state = params.state ?? EMPTY_OBJECT;
  return evaluateRenderProp(element, renderProp, outProps, state);
}
function useRenderElementProps(componentProps, params, renderProp) {
  const {
    className: classNameProp,
    style: styleProp
  } = componentProps;
  const {
    state = EMPTY_OBJECT,
    ref,
    props,
    stateAttributesMapping,
    enabled = true
  } = params;
  const className = enabled ? resolveClassName(classNameProp, state) : void 0;
  const style = enabled ? resolveStyle(styleProp, state) : void 0;
  const stateProps = enabled ? getStateAttributesProps(state, stateAttributesMapping) : EMPTY_OBJECT;
  const resolvedProps = enabled && props ? resolveRenderFunctionProps(props) : void 0;
  const outProps = enabled ? mergeObjects(stateProps, resolvedProps) ?? {} : EMPTY_OBJECT;
  if (typeof document !== "undefined") {
    if (!enabled) {
      void useMergedRefs(null, null);
    } else if (Array.isArray(ref)) {
      outProps.ref = useMergedRefsN([outProps.ref, getReactElementRef(renderProp), ...ref]);
    } else {
      outProps.ref = useMergedRefs(outProps.ref, getReactElementRef(renderProp), ref);
    }
  }
  if (!enabled) {
    return EMPTY_OBJECT;
  }
  if (className !== void 0) {
    outProps.className = mergeClassNames(outProps.className, className);
  }
  if (style !== void 0) {
    outProps.style = mergeObjects(outProps.style, style);
  }
  return outProps;
}
function resolveRenderFunctionProps(props) {
  if (Array.isArray(props)) {
    return mergePropsN(props);
  }
  return mergeProps(void 0, props);
}
var REACT_LAZY_TYPE = /* @__PURE__ */ Symbol.for("react.lazy");
var COMPONENT_IDENTIFIER_PATTERN = /^[A-Z][A-Za-z0-9$]*$/;
var LOWERCASE_CHARACTER_PATTERN = /[a-z]/;
function unwrapLazyRenderProp(render) {
  if (render?.$$typeof !== REACT_LAZY_TYPE) {
    return render;
  }
  const unwrapped = React5.Children.toArray(render)[0];
  return /* @__PURE__ */ React5.isValidElement(unwrapped) ? unwrapped : render;
}
function evaluateRenderProp(element, render, props, state) {
  if (render) {
    if (typeof render === "function") {
      if (true) {
        warnIfRenderPropLooksLikeComponent(render);
      }
      return render(props, state);
    }
    const mergedProps = mergeProps(props, render.props);
    mergedProps.ref = props.ref;
    if (true) {
      if (!/* @__PURE__ */ React5.isValidElement(render)) {
        throw new Error(["Base UI: The `render` prop was provided an invalid React element as `React.isValidElement(render)` is `false`.", "A valid React element must be provided to the `render` prop because it is cloned with props to replace the default element.", "https://base-ui.com/r/invalid-render-prop"].join("\n"));
      }
    }
    return /* @__PURE__ */ React5.cloneElement(render, mergedProps);
  }
  return renderTag(element, props);
}
function warnIfRenderPropLooksLikeComponent(renderFn) {
  const functionName = renderFn.name;
  if (functionName.length === 0) {
    return;
  }
  if (!COMPONENT_IDENTIFIER_PATTERN.test(functionName)) {
    return;
  }
  if (!LOWERCASE_CHARACTER_PATTERN.test(functionName)) {
    return;
  }
  warn(`The \`render\` prop received a function named \`${functionName}\` that starts with an uppercase letter.`, "This usually means a React component was passed directly as `render={Component}`.", "Base UI calls `render` as a plain function, which can break the Rules of Hooks during reconciliation.", "If this is an intentional render callback, rename it to start with a lowercase letter.", "Use `render={<Component />}` or `render={(props) => <Component {...props} />}` instead.", "https://base-ui.com/r/invalid-render-prop");
}
function renderTag(Tag, props) {
  if (Tag === "button") {
    return /* @__PURE__ */ (0, import_react.createElement)("button", {
      type: "button",
      ...props,
      key: props.key
    });
  }
  if (Tag === "img") {
    return /* @__PURE__ */ (0, import_react.createElement)("img", {
      alt: "",
      ...props,
      key: props.key
    });
  }
  return /* @__PURE__ */ React5.createElement(Tag, props);
}

// node_modules/clsx/dist/clsx.mjs
function r(e) {
  var t, f, n = "";
  if ("string" == typeof e || "number" == typeof e) n += e;
  else if ("object" == typeof e) if (Array.isArray(e)) {
    var o = e.length;
    for (t = 0; t < o; t++) e[t] && (f = r(e[t])) && (n && (n += " "), n += f);
  } else for (f in e) e[f] && (n && (n += " "), n += f);
  return n;
}
function clsx() {
  for (var e, t, f = 0, n = "", o = arguments.length; f < o; f++) (e = arguments[f]) && (t = r(e)) && (n && (n += " "), n += t);
  return n;
}
var clsx_default = clsx;

// node_modules/@base-ui/react/use-render/useRender.mjs
function useRender(params) {
  return useRenderElement(params.defaultTagName ?? "div", params, params);
}

// node_modules/@wordpress/ui/build-module/text/text.mjs
var import_element = __toESM(require_element(), 1);
var STYLE_HASH_ATTRIBUTE = "data-wp-hash";
function getRuntime() {
  const globalScope = globalThis;
  if (globalScope.__wpStyleRuntime) {
    return globalScope.__wpStyleRuntime;
  }
  globalScope.__wpStyleRuntime = {
    documents: /* @__PURE__ */ new Map(),
    styles: /* @__PURE__ */ new Map(),
    injectedStyles: /* @__PURE__ */ new WeakMap()
  };
  if (typeof document !== "undefined") {
    registerDocument(document);
  }
  return globalScope.__wpStyleRuntime;
}
function documentContainsStyleHash(targetDocument, hash) {
  if (!targetDocument.head) {
    return false;
  }
  for (const style of targetDocument.head.querySelectorAll(
    `style[${STYLE_HASH_ATTRIBUTE}]`
  )) {
    if (style.getAttribute(STYLE_HASH_ATTRIBUTE) === hash) {
      return true;
    }
  }
  return false;
}
function injectStyle(targetDocument, hash, css) {
  if (!targetDocument.head) {
    return;
  }
  const runtime = getRuntime();
  let injectedStyles = runtime.injectedStyles.get(targetDocument);
  if (!injectedStyles) {
    injectedStyles = /* @__PURE__ */ new Set();
    runtime.injectedStyles.set(targetDocument, injectedStyles);
  }
  if (injectedStyles.has(hash)) {
    return;
  }
  if (documentContainsStyleHash(targetDocument, hash)) {
    injectedStyles.add(hash);
    return;
  }
  const style = targetDocument.createElement("style");
  style.setAttribute(STYLE_HASH_ATTRIBUTE, hash);
  style.appendChild(targetDocument.createTextNode(css));
  targetDocument.head.appendChild(style);
  injectedStyles.add(hash);
}
function registerDocument(targetDocument) {
  const runtime = getRuntime();
  runtime.documents.set(
    targetDocument,
    (runtime.documents.get(targetDocument) ?? 0) + 1
  );
  for (const [hash, css] of runtime.styles) {
    injectStyle(targetDocument, hash, css);
  }
  return () => {
    const count = runtime.documents.get(targetDocument);
    if (count === void 0) {
      return;
    }
    if (count <= 1) {
      runtime.documents.delete(targetDocument);
      return;
    }
    runtime.documents.set(targetDocument, count - 1);
  };
}
function registerStyle(hash, css) {
  const runtime = getRuntime();
  runtime.styles.set(hash, css);
  for (const targetDocument of runtime.documents.keys()) {
    injectStyle(targetDocument, hash, css);
  }
}
if (typeof process === "undefined" || true) {
  registerStyle("3167e7d116", '@layer wp-ui{@layer utilities, components, compositions, overrides;@layer components{._83ed8a8da5dd50ea__text{text-wrap:pretty;margin:0}._14437cfb77831647__heading-2xl{--_gcd-heading-font-size:var(--wpds-typography-font-size-2xl,32px);--_gcd-heading-font-weight:var(--wpds-typography-font-weight-emphasis,600);--_gcd-p-font-size:var(--wpds-typography-font-size-2xl,32px);--_gcd-p-line-height:var(--wpds-typography-line-height-2xl,40px);font-size:var(--wpds-typography-font-size-2xl,32px);line-height:var(--wpds-typography-line-height-2xl,40px)}._14437cfb77831647__heading-2xl,._3c78b7fa9b4072dd__heading-xl{font-family:var(--wpds-typography-font-family-heading,-apple-system,system-ui,"Segoe UI","Roboto","Oxygen-Sans","Ubuntu","Cantarell","Helvetica Neue",sans-serif);font-weight:var(--wpds-typography-font-weight-emphasis,600)}._3c78b7fa9b4072dd__heading-xl{--_gcd-heading-font-size:var(--wpds-typography-font-size-xl,20px);--_gcd-heading-font-weight:var(--wpds-typography-font-weight-emphasis,600);--_gcd-p-font-size:var(--wpds-typography-font-size-xl,20px);--_gcd-p-line-height:var(--wpds-typography-line-height-md,24px);font-size:var(--wpds-typography-font-size-xl,20px);line-height:var(--wpds-typography-line-height-md,24px)}.aa58f227716bcde2__heading-lg{--_gcd-heading-font-size:var(--wpds-typography-font-size-lg,15px);--_gcd-heading-font-weight:var(--wpds-typography-font-weight-emphasis,600);--_gcd-p-font-size:var(--wpds-typography-font-size-lg,15px);--_gcd-p-line-height:var(--wpds-typography-line-height-sm,20px);font-size:var(--wpds-typography-font-size-lg,15px)}.aa58f227716bcde2__heading-lg,.fc4da56d8dfe52c4__heading-md{font-family:var(--wpds-typography-font-family-heading,-apple-system,system-ui,"Segoe UI","Roboto","Oxygen-Sans","Ubuntu","Cantarell","Helvetica Neue",sans-serif);font-weight:var(--wpds-typography-font-weight-emphasis,600);line-height:var(--wpds-typography-line-height-sm,20px)}.fc4da56d8dfe52c4__heading-md{--_gcd-heading-font-size:var(--wpds-typography-font-size-md,13px);--_gcd-heading-font-weight:var(--wpds-typography-font-weight-emphasis,600);--_gcd-p-font-size:var(--wpds-typography-font-size-md,13px);--_gcd-p-line-height:var(--wpds-typography-line-height-sm,20px);font-size:var(--wpds-typography-font-size-md,13px)}.a9b78c7c82e8dff7__heading-sm{--_gcd-heading-font-size:var(--wpds-typography-font-size-xs,11px);--_gcd-heading-font-weight:var(--wpds-typography-font-weight-emphasis,600);--_gcd-p-font-size:var(--wpds-typography-font-size-xs,11px);--_gcd-p-line-height:var(--wpds-typography-line-height-xs,16px);font-family:var(--wpds-typography-font-family-heading,-apple-system,system-ui,"Segoe UI","Roboto","Oxygen-Sans","Ubuntu","Cantarell","Helvetica Neue",sans-serif);font-size:var(--wpds-typography-font-size-xs,11px);font-weight:var(--wpds-typography-font-weight-emphasis,600);line-height:var(--wpds-typography-line-height-xs,16px);text-transform:uppercase}._305ff559e52180d5__body-xl{--_gcd-heading-font-size:var(--wpds-typography-font-size-xl,20px);--_gcd-heading-font-weight:var(--wpds-typography-font-weight-default,400);--_gcd-p-font-size:var(--wpds-typography-font-size-xl,20px);--_gcd-p-line-height:var(--wpds-typography-line-height-xl,32px);font-size:var(--wpds-typography-font-size-xl,20px);line-height:var(--wpds-typography-line-height-xl,32px)}._305ff559e52180d5__body-xl,.ca1aa3fc2029e958__body-lg{font-family:var(--wpds-typography-font-family-body,-apple-system,system-ui,"Segoe UI","Roboto","Oxygen-Sans","Ubuntu","Cantarell","Helvetica Neue",sans-serif);font-weight:var(--wpds-typography-font-weight-default,400)}.ca1aa3fc2029e958__body-lg{--_gcd-heading-font-size:var(--wpds-typography-font-size-lg,15px);--_gcd-heading-font-weight:var(--wpds-typography-font-weight-default,400);--_gcd-p-font-size:var(--wpds-typography-font-size-lg,15px);--_gcd-p-line-height:var(--wpds-typography-line-height-md,24px);font-size:var(--wpds-typography-font-size-lg,15px);line-height:var(--wpds-typography-line-height-md,24px)}._131101940be12424__body-md{--_gcd-heading-font-size:var(--wpds-typography-font-size-md,13px);--_gcd-heading-font-weight:var(--wpds-typography-font-weight-default,400);--_gcd-p-font-size:var(--wpds-typography-font-size-md,13px);--_gcd-p-line-height:var(--wpds-typography-line-height-sm,20px);font-size:var(--wpds-typography-font-size-md,13px);line-height:var(--wpds-typography-line-height-sm,20px)}._0e8d87a42c1f75fa__body-sm,._131101940be12424__body-md{font-family:var(--wpds-typography-font-family-body,-apple-system,system-ui,"Segoe UI","Roboto","Oxygen-Sans","Ubuntu","Cantarell","Helvetica Neue",sans-serif);font-weight:var(--wpds-typography-font-weight-default,400)}._0e8d87a42c1f75fa__body-sm{--_gcd-heading-font-size:var(--wpds-typography-font-size-sm,12px);--_gcd-heading-font-weight:var(--wpds-typography-font-weight-default,400);--_gcd-p-font-size:var(--wpds-typography-font-size-sm,12px);--_gcd-p-line-height:var(--wpds-typography-line-height-xs,16px);font-size:var(--wpds-typography-font-size-sm,12px);line-height:var(--wpds-typography-line-height-xs,16px)}}}');
}
var style_default = { "text": "_83ed8a8da5dd50ea__text", "heading-2xl": "_14437cfb77831647__heading-2xl", "heading-xl": "_3c78b7fa9b4072dd__heading-xl", "heading-lg": "aa58f227716bcde2__heading-lg", "heading-md": "fc4da56d8dfe52c4__heading-md", "heading-sm": "a9b78c7c82e8dff7__heading-sm", "body-xl": "_305ff559e52180d5__body-xl", "body-lg": "ca1aa3fc2029e958__body-lg", "body-md": "_131101940be12424__body-md", "body-sm": "_0e8d87a42c1f75fa__body-sm" };
if (typeof process === "undefined" || true) {
  registerStyle("abb19c3171", "._6defc79820e382c6__button{box-sizing:var(--_gcd-button-box-sizing,border-box);font-family:var(--_gcd-button-font-family,inherit);font-size:var(--_gcd-button-font-size,inherit);font-weight:var(--_gcd-button-font-weight,inherit)}.d2cff2e5dea83bd1__input{box-sizing:var(--_gcd-input-box-sizing,border-box);font-family:var(--_gcd-input-font-family,inherit);font-size:var(--_gcd-input-font-size,inherit);font-weight:var(--_gcd-input-font-weight,inherit);margin:var(--_gcd-input-margin,0);&::placeholder{color:var(--_gcd-input-placeholder-color,var(--wpds-color-foreground-interactive-neutral-weak,#707070))}&:is(textarea,[type=text],[type=password],[type=color],[type=date],[type=datetime],[type=datetime-local],[type=email],[type=month],[type=number],[type=search],[type=tel],[type=time],[type=url],[type=week]){background-color:var(--_gcd-input-background-color,transparent);border:var(--_gcd-input-border,none);border-radius:var(--_gcd-input-border-radius,0);box-shadow:var(--_gcd-input-box-shadow,0 0 0 transparent);color:var(--_gcd-input-color,var(--wpds-color-foreground-interactive-neutral,#1e1e1e));&:focus{border-color:var(--_gcd-input-border-color-focus,var(--wp-admin-theme-color));box-shadow:var(--_gcd-input-box-shadow-focus,none);outline:var(--_gcd-input-outline-focus,none)}&:disabled{background:var(--_gcd-input-background-disabled,transparent);border-color:var(--_gcd-input-border-color-disabled,transparent);box-shadow:var(--_gcd-input-box-shadow-disabled,none);color:var(--_gcd-input-color-disabled,var(--wpds-color-foreground-interactive-neutral-disabled,#8d8d8d))}}&:is(textarea,[type=text],[type=password],[type=date],[type=datetime],[type=datetime-local],[type=email],[type=month],[type=number],[type=search],[type=tel],[type=time],[type=url],[type=week]){line-height:var(--_gcd-input-line-height,inherit);min-height:var(--_gcd-input-min-height,auto);padding:var(--_gcd-input-padding,0)}}._547d86373d02e108__textarea{box-sizing:var(--_gcd-textarea-box-sizing,border-box);overflow:var(--_gcd-textarea-overflow,auto);resize:var(--_gcd-textarea-resize,block)}._8c15fd0ed9f28ba4__div{outline:var(--_gcd-div-outline,0 solid transparent)}p._43cec3e1eec1066d__p{font-size:var(--_gcd-p-font-size,13px);line-height:var(--_gcd-p-line-height,1.5);margin:var(--_gcd-p-margin,0)}:is(h1,h2,h3,h4,h5,h6).e97669c6d9a38497__heading{color:var(--_gcd-heading-color,var(--wpds-color-foreground-content-neutral,#1e1e1e));font-size:var(--_gcd-heading-font-size,inherit);font-weight:var(--_gcd-heading-font-weight,var(--wpds-typography-font-weight-emphasis,600));margin:var(--_gcd-heading-margin,0)}._2c0831b0499dbd6e__a,._2c0831b0499dbd6e__a:is(:hover,:focus,:active){border-radius:var(--_gcd-a-border-radius,0);box-shadow:var(--_gcd-a-box-shadow,none);color:var(--_gcd-a-color,inherit);outline:var(--_gcd-a-outline,0 solid transparent);transition:var(--_gcd-a-transition,none)}.c59a0ebebd71fa4a__ol{list-style:var(--_gcd-ol-list-style,none);margin:var(--_gcd-ol-margin,0);padding-block:var(--_gcd-ol-padding-block,0);padding-inline:var(--_gcd-ol-padding-inline,0)}._46b5cb0c8e24e8c9__li{margin:var(--_gcd-li-margin,0)}[role=treeitem] span._400bf7ee0c6061a9__span[aria-hidden]{display:var(--_gcd-span-display,inline);font-family:var(--_gcd-span-font-family,inherit);font-size:var(--_gcd-span-font-size,inherit);line-height:var(--_gcd-span-line-height,1);pointer-events:var(--_gcd-span-pointer-events,auto);position:var(--_gcd-span-position,static)}");
}
var global_css_defense_default = { "button": "_6defc79820e382c6__button", "input": "d2cff2e5dea83bd1__input", "textarea": "_547d86373d02e108__textarea", "div": "_8c15fd0ed9f28ba4__div", "p": "_43cec3e1eec1066d__p", "heading": "e97669c6d9a38497__heading", "a": "_2c0831b0499dbd6e__a", "ol": "c59a0ebebd71fa4a__ol", "li": "_46b5cb0c8e24e8c9__li", "span": "_400bf7ee0c6061a9__span" };
var Text = (0, import_element.forwardRef)(
  function UnforwardedText({ variant = "body-md", render, className, ...props }, ref) {
    const element = useRender({
      render,
      defaultTagName: "span",
      ref,
      props: mergeProps(props, {
        className: clsx_default(
          style_default.text,
          global_css_defense_default.heading,
          global_css_defense_default.p,
          style_default[variant],
          className
        )
      })
    });
    return element;
  }
);

// node_modules/@wordpress/ui/build-module/link/link.mjs
var import_element2 = __toESM(require_element(), 1);
var import_i18n = __toESM(require_i18n(), 1);
var import_jsx_runtime = __toESM(require_jsx_runtime(), 1);
var STYLE_HASH_ATTRIBUTE2 = "data-wp-hash";
function getRuntime2() {
  const globalScope = globalThis;
  if (globalScope.__wpStyleRuntime) {
    return globalScope.__wpStyleRuntime;
  }
  globalScope.__wpStyleRuntime = {
    documents: /* @__PURE__ */ new Map(),
    styles: /* @__PURE__ */ new Map(),
    injectedStyles: /* @__PURE__ */ new WeakMap()
  };
  if (typeof document !== "undefined") {
    registerDocument2(document);
  }
  return globalScope.__wpStyleRuntime;
}
function documentContainsStyleHash2(targetDocument, hash) {
  if (!targetDocument.head) {
    return false;
  }
  for (const style of targetDocument.head.querySelectorAll(
    `style[${STYLE_HASH_ATTRIBUTE2}]`
  )) {
    if (style.getAttribute(STYLE_HASH_ATTRIBUTE2) === hash) {
      return true;
    }
  }
  return false;
}
function injectStyle2(targetDocument, hash, css) {
  if (!targetDocument.head) {
    return;
  }
  const runtime = getRuntime2();
  let injectedStyles = runtime.injectedStyles.get(targetDocument);
  if (!injectedStyles) {
    injectedStyles = /* @__PURE__ */ new Set();
    runtime.injectedStyles.set(targetDocument, injectedStyles);
  }
  if (injectedStyles.has(hash)) {
    return;
  }
  if (documentContainsStyleHash2(targetDocument, hash)) {
    injectedStyles.add(hash);
    return;
  }
  const style = targetDocument.createElement("style");
  style.setAttribute(STYLE_HASH_ATTRIBUTE2, hash);
  style.appendChild(targetDocument.createTextNode(css));
  targetDocument.head.appendChild(style);
  injectedStyles.add(hash);
}
function registerDocument2(targetDocument) {
  const runtime = getRuntime2();
  runtime.documents.set(
    targetDocument,
    (runtime.documents.get(targetDocument) ?? 0) + 1
  );
  for (const [hash, css] of runtime.styles) {
    injectStyle2(targetDocument, hash, css);
  }
  return () => {
    const count = runtime.documents.get(targetDocument);
    if (count === void 0) {
      return;
    }
    if (count <= 1) {
      runtime.documents.delete(targetDocument);
      return;
    }
    runtime.documents.set(targetDocument, count - 1);
  };
}
function registerStyle2(hash, css) {
  const runtime = getRuntime2();
  runtime.styles.set(hash, css);
  for (const targetDocument of runtime.documents.keys()) {
    injectStyle2(targetDocument, hash, css);
  }
}
if (typeof process === "undefined" || true) {
  registerStyle2("10f3806643", "@layer wp-ui{@layer utilities, components, compositions, overrides;@layer utilities{._336cd3e4e743482f__box-sizing{box-sizing:border-box;*,:after,:before{box-sizing:inherit}}}}");
}
var resets_default = { "box-sizing": "_336cd3e4e743482f__box-sizing" };
if (typeof process === "undefined" || true) {
  registerStyle2("7c3267f794", "@layer wp-ui{@layer utilities, components, compositions, overrides;@layer utilities{.af79fb116edb0dd7__outset-ring--focus:focus,.dfcfdc28396e5d98__outset-ring--focus-visible:focus-visible,.e5cd9ee879f6403a__outset-ring--focus-within:focus-within{--_gcd-a-outline:var(--wpds-border-width-focus,var(--wp-admin-border-width-focus,2px)) solid var(--focus-color,var(--wpds-color-stroke-focus,var(--wp-admin-theme-color,#3858e9)));--_gcd-div-outline:var(--wpds-border-width-focus,var(--wp-admin-border-width-focus,2px)) solid var(--focus-color,var(--wpds-color-stroke-focus,var(--wp-admin-theme-color,#3858e9)));outline:var(--wpds-border-width-focus,var(--wp-admin-border-width-focus,2px)) solid var(--focus-color,var(--wpds-color-stroke-focus,var(--wp-admin-theme-color,#3858e9)));outline-offset:var(--wpds-border-width-focus,var(--wp-admin-border-width-focus,2px))}._3c9f5ee9fc9c136d__outset-ring--focus-within-except-active:focus-within,.abc777e9713fa711__outset-ring--focus-except-active:focus{outline:none}._3c9f5ee9fc9c136d__outset-ring--focus-within-except-active:focus-within:not(:has(:active)),.abc777e9713fa711__outset-ring--focus-except-active:focus:not(:active){--_gcd-a-outline:var(--wpds-border-width-focus,var(--wp-admin-border-width-focus,2px)) solid var(--focus-color,var(--wpds-color-stroke-focus,var(--wp-admin-theme-color,#3858e9)));--_gcd-div-outline:var(--wpds-border-width-focus,var(--wp-admin-border-width-focus,2px)) solid var(--focus-color,var(--wpds-color-stroke-focus,var(--wp-admin-theme-color,#3858e9)));outline:var(--wpds-border-width-focus,var(--wp-admin-border-width-focus,2px)) solid var(--focus-color,var(--wpds-color-stroke-focus,var(--wp-admin-theme-color,#3858e9)));outline-offset:var(--wpds-border-width-focus,var(--wp-admin-border-width-focus,2px))}}}");
}
var focus_module_default = { "outset-ring--focus": "af79fb116edb0dd7__outset-ring--focus", "outset-ring--focus-visible": "dfcfdc28396e5d98__outset-ring--focus-visible", "outset-ring--focus-within": "e5cd9ee879f6403a__outset-ring--focus-within", "outset-ring--focus-except-active": "abc777e9713fa711__outset-ring--focus-except-active", "outset-ring--focus-within-except-active": "_3c9f5ee9fc9c136d__outset-ring--focus-within-except-active" };
if (typeof process === "undefined" || true) {
  registerStyle2("888e86d20a", '@layer wp-ui{@layer utilities, components, compositions, overrides;@layer components{.d4250949359b05ce__link{--_gcd-a-border-radius:var(--wpds-border-radius-sm,2px);border-radius:var(--wpds-border-radius-sm,2px);text-decoration-thickness:from-font;text-underline-offset:.2em}.f037c632480d4e11__link-with-icon{text-decoration-line:none}._8dc7567f9ff415bf__link-contents{text-decoration:inherit;text-decoration-line:underline}.c6055659b8e2cd2c__is-brand,.c6055659b8e2cd2c__is-brand:visited{--_gcd-a-color:var(--wpds-color-foreground-interactive-brand,var(--wp-admin-theme-color,#3858e9));color:var(--wpds-color-foreground-interactive-brand,var(--wp-admin-theme-color,#3858e9))}.c6055659b8e2cd2c__is-brand:active,.c6055659b8e2cd2c__is-brand:hover{--_gcd-a-color:var(--wpds-color-foreground-interactive-brand-active,color-mix(in oklch,var(--wp-admin-theme-color,#3858e9) 52%,#000));color:var(--wpds-color-foreground-interactive-brand-active,color-mix(in oklch,var(--wp-admin-theme-color,#3858e9) 52%,#000))}._92e0dfcaeee15b88__is-neutral,._92e0dfcaeee15b88__is-neutral:visited{--_gcd-a-color:var(--wpds-color-foreground-interactive-neutral,#1e1e1e);color:var(--wpds-color-foreground-interactive-neutral,#1e1e1e);text-decoration-color:var(--wpds-color-stroke-interactive-neutral,#8d8d8d)}._92e0dfcaeee15b88__is-neutral:active,._92e0dfcaeee15b88__is-neutral:hover{--_gcd-a-color:var(--wpds-color-foreground-interactive-neutral-active,#1e1e1e);color:var(--wpds-color-foreground-interactive-neutral-active,#1e1e1e)}.cf122a9bf1035d42__is-unstyled{--_gcd-a-border-radius:0;--_gcd-a-color:inherit;color:inherit;text-decoration:none}._0cb411afac4c86c7__link-icon{font-weight:var(--wpds-typography-font-weight-default,400);line-height:1;margin-inline-start:var(--wpds-dimension-padding-xs,4px);text-decoration:none}._0cb411afac4c86c7__link-icon:after{content:"\\2060\\2197"}._0cb411afac4c86c7__link-icon:dir(rtl):after{content:"\\2060\\2196"}}}');
}
var style_default2 = { "link": "d4250949359b05ce__link", "link-with-icon": "f037c632480d4e11__link-with-icon", "link-contents": "_8dc7567f9ff415bf__link-contents", "is-brand": "c6055659b8e2cd2c__is-brand", "is-neutral": "_92e0dfcaeee15b88__is-neutral", "is-unstyled": "cf122a9bf1035d42__is-unstyled", "link-icon": "_0cb411afac4c86c7__link-icon" };
if (typeof process === "undefined" || true) {
  registerStyle2("abb19c3171", "._6defc79820e382c6__button{box-sizing:var(--_gcd-button-box-sizing,border-box);font-family:var(--_gcd-button-font-family,inherit);font-size:var(--_gcd-button-font-size,inherit);font-weight:var(--_gcd-button-font-weight,inherit)}.d2cff2e5dea83bd1__input{box-sizing:var(--_gcd-input-box-sizing,border-box);font-family:var(--_gcd-input-font-family,inherit);font-size:var(--_gcd-input-font-size,inherit);font-weight:var(--_gcd-input-font-weight,inherit);margin:var(--_gcd-input-margin,0);&::placeholder{color:var(--_gcd-input-placeholder-color,var(--wpds-color-foreground-interactive-neutral-weak,#707070))}&:is(textarea,[type=text],[type=password],[type=color],[type=date],[type=datetime],[type=datetime-local],[type=email],[type=month],[type=number],[type=search],[type=tel],[type=time],[type=url],[type=week]){background-color:var(--_gcd-input-background-color,transparent);border:var(--_gcd-input-border,none);border-radius:var(--_gcd-input-border-radius,0);box-shadow:var(--_gcd-input-box-shadow,0 0 0 transparent);color:var(--_gcd-input-color,var(--wpds-color-foreground-interactive-neutral,#1e1e1e));&:focus{border-color:var(--_gcd-input-border-color-focus,var(--wp-admin-theme-color));box-shadow:var(--_gcd-input-box-shadow-focus,none);outline:var(--_gcd-input-outline-focus,none)}&:disabled{background:var(--_gcd-input-background-disabled,transparent);border-color:var(--_gcd-input-border-color-disabled,transparent);box-shadow:var(--_gcd-input-box-shadow-disabled,none);color:var(--_gcd-input-color-disabled,var(--wpds-color-foreground-interactive-neutral-disabled,#8d8d8d))}}&:is(textarea,[type=text],[type=password],[type=date],[type=datetime],[type=datetime-local],[type=email],[type=month],[type=number],[type=search],[type=tel],[type=time],[type=url],[type=week]){line-height:var(--_gcd-input-line-height,inherit);min-height:var(--_gcd-input-min-height,auto);padding:var(--_gcd-input-padding,0)}}._547d86373d02e108__textarea{box-sizing:var(--_gcd-textarea-box-sizing,border-box);overflow:var(--_gcd-textarea-overflow,auto);resize:var(--_gcd-textarea-resize,block)}._8c15fd0ed9f28ba4__div{outline:var(--_gcd-div-outline,0 solid transparent)}p._43cec3e1eec1066d__p{font-size:var(--_gcd-p-font-size,13px);line-height:var(--_gcd-p-line-height,1.5);margin:var(--_gcd-p-margin,0)}:is(h1,h2,h3,h4,h5,h6).e97669c6d9a38497__heading{color:var(--_gcd-heading-color,var(--wpds-color-foreground-content-neutral,#1e1e1e));font-size:var(--_gcd-heading-font-size,inherit);font-weight:var(--_gcd-heading-font-weight,var(--wpds-typography-font-weight-emphasis,600));margin:var(--_gcd-heading-margin,0)}._2c0831b0499dbd6e__a,._2c0831b0499dbd6e__a:is(:hover,:focus,:active){border-radius:var(--_gcd-a-border-radius,0);box-shadow:var(--_gcd-a-box-shadow,none);color:var(--_gcd-a-color,inherit);outline:var(--_gcd-a-outline,0 solid transparent);transition:var(--_gcd-a-transition,none)}.c59a0ebebd71fa4a__ol{list-style:var(--_gcd-ol-list-style,none);margin:var(--_gcd-ol-margin,0);padding-block:var(--_gcd-ol-padding-block,0);padding-inline:var(--_gcd-ol-padding-inline,0)}._46b5cb0c8e24e8c9__li{margin:var(--_gcd-li-margin,0)}[role=treeitem] span._400bf7ee0c6061a9__span[aria-hidden]{display:var(--_gcd-span-display,inline);font-family:var(--_gcd-span-font-family,inherit);font-size:var(--_gcd-span-font-size,inherit);line-height:var(--_gcd-span-line-height,1);pointer-events:var(--_gcd-span-pointer-events,auto);position:var(--_gcd-span-position,static)}");
}
var global_css_defense_default2 = { "button": "_6defc79820e382c6__button", "input": "d2cff2e5dea83bd1__input", "textarea": "_547d86373d02e108__textarea", "div": "_8c15fd0ed9f28ba4__div", "p": "_43cec3e1eec1066d__p", "heading": "e97669c6d9a38497__heading", "a": "_2c0831b0499dbd6e__a", "ol": "c59a0ebebd71fa4a__ol", "li": "_46b5cb0c8e24e8c9__li", "span": "_400bf7ee0c6061a9__span" };
var Link = (0, import_element2.forwardRef)(
  function UnforwardedLink({
    children,
    variant = "default",
    tone = "brand",
    openInNewTab = false,
    target,
    render,
    className,
    ...props
  }, ref) {
    const shouldShowNewTabIndicator = openInNewTab || /^_blank$/i.test(target ?? "");
    const element = useRender({
      render,
      defaultTagName: "a",
      ref,
      props: mergeProps(props, {
        className: clsx_default(
          global_css_defense_default2.a,
          resets_default["box-sizing"],
          focus_module_default["outset-ring--focus-except-active"],
          variant !== "unstyled" && style_default2.link,
          variant !== "unstyled" && shouldShowNewTabIndicator && style_default2["link-with-icon"],
          variant !== "unstyled" && style_default2[`is-${tone}`],
          variant === "unstyled" && style_default2["is-unstyled"],
          className
        ),
        target: target ?? (openInNewTab ? "_blank" : void 0),
        children: /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(import_jsx_runtime.Fragment, { children: [
          shouldShowNewTabIndicator && variant !== "unstyled" ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("span", { className: style_default2["link-contents"], children }) : children,
          shouldShowNewTabIndicator && /* @__PURE__ */ (0, import_jsx_runtime.jsx)(
            "span",
            {
              className: style_default2["link-icon"],
              role: "img",
              "aria-label": (
                /* translators: accessibility text appended to link text */
                (0, import_i18n.__)("(opens in a new tab)")
              )
            }
          )
        ] })
      })
    });
    return element;
  }
);

// node_modules/@wordpress/ui/build-module/stack/stack.mjs
var import_element3 = __toESM(require_element(), 1);
var STYLE_HASH_ATTRIBUTE3 = "data-wp-hash";
function getRuntime3() {
  const globalScope = globalThis;
  if (globalScope.__wpStyleRuntime) {
    return globalScope.__wpStyleRuntime;
  }
  globalScope.__wpStyleRuntime = {
    documents: /* @__PURE__ */ new Map(),
    styles: /* @__PURE__ */ new Map(),
    injectedStyles: /* @__PURE__ */ new WeakMap()
  };
  if (typeof document !== "undefined") {
    registerDocument3(document);
  }
  return globalScope.__wpStyleRuntime;
}
function documentContainsStyleHash3(targetDocument, hash) {
  if (!targetDocument.head) {
    return false;
  }
  for (const style of targetDocument.head.querySelectorAll(
    `style[${STYLE_HASH_ATTRIBUTE3}]`
  )) {
    if (style.getAttribute(STYLE_HASH_ATTRIBUTE3) === hash) {
      return true;
    }
  }
  return false;
}
function injectStyle3(targetDocument, hash, css) {
  if (!targetDocument.head) {
    return;
  }
  const runtime = getRuntime3();
  let injectedStyles = runtime.injectedStyles.get(targetDocument);
  if (!injectedStyles) {
    injectedStyles = /* @__PURE__ */ new Set();
    runtime.injectedStyles.set(targetDocument, injectedStyles);
  }
  if (injectedStyles.has(hash)) {
    return;
  }
  if (documentContainsStyleHash3(targetDocument, hash)) {
    injectedStyles.add(hash);
    return;
  }
  const style = targetDocument.createElement("style");
  style.setAttribute(STYLE_HASH_ATTRIBUTE3, hash);
  style.appendChild(targetDocument.createTextNode(css));
  targetDocument.head.appendChild(style);
  injectedStyles.add(hash);
}
function registerDocument3(targetDocument) {
  const runtime = getRuntime3();
  runtime.documents.set(
    targetDocument,
    (runtime.documents.get(targetDocument) ?? 0) + 1
  );
  for (const [hash, css] of runtime.styles) {
    injectStyle3(targetDocument, hash, css);
  }
  return () => {
    const count = runtime.documents.get(targetDocument);
    if (count === void 0) {
      return;
    }
    if (count <= 1) {
      runtime.documents.delete(targetDocument);
      return;
    }
    runtime.documents.set(targetDocument, count - 1);
  };
}
function registerStyle3(hash, css) {
  const runtime = getRuntime3();
  runtime.styles.set(hash, css);
  for (const targetDocument of runtime.documents.keys()) {
    injectStyle3(targetDocument, hash, css);
  }
}
if (typeof process === "undefined" || true) {
  registerStyle3("32aba35fe1", "@layer wp-ui{@layer utilities, components, compositions, overrides;@layer components{._19ce0419607e1896__stack{display:flex}}}");
}
var style_default3 = { "stack": "_19ce0419607e1896__stack" };
var gapTokens = {
  xs: "var(--wpds-dimension-gap-xs, 4px)",
  sm: "var(--wpds-dimension-gap-sm, 8px)",
  md: "var(--wpds-dimension-gap-md, 12px)",
  lg: "var(--wpds-dimension-gap-lg, 16px)",
  xl: "var(--wpds-dimension-gap-xl, 24px)",
  "2xl": "var(--wpds-dimension-gap-2xl, 32px)",
  "3xl": "var(--wpds-dimension-gap-3xl, 40px)"
};
var Stack = (0, import_element3.forwardRef)(
  function UnforwardedStack({ direction, gap, align, justify, wrap, render, ...props }, ref) {
    const style = {
      gap: gap && gapTokens[gap],
      alignItems: align,
      justifyContent: justify,
      flexDirection: direction,
      flexWrap: wrap
    };
    const element = useRender({
      render,
      ref,
      props: mergeProps(props, {
        style,
        className: style_default3.stack
      })
    });
    return element;
  }
);

// node_modules/@wordpress/admin-ui/build-module/navigable-region/index.mjs
var import_element4 = __toESM(require_element(), 1);
var import_jsx_runtime2 = __toESM(require_jsx_runtime(), 1);
var NavigableRegion = (0, import_element4.forwardRef)(
  ({ children, className, ariaLabel, as: Tag = "div", ...props }, ref) => {
    return /* @__PURE__ */ (0, import_jsx_runtime2.jsx)(
      Tag,
      {
        ref,
        className: clsx_default("admin-ui-navigable-region", className),
        "aria-label": ariaLabel,
        role: "region",
        tabIndex: "-1",
        ...props,
        children
      }
    );
  }
);
NavigableRegion.displayName = "NavigableRegion";
var navigable_region_default = NavigableRegion;

// node_modules/@wordpress/admin-ui/build-module/navigation/index.mjs
var import_i18n2 = __toESM(require_i18n(), 1);
var import_jsx_runtime3 = __toESM(require_jsx_runtime(), 1);
var STYLE_HASH_ATTRIBUTE4 = "data-wp-hash";
function getRuntime4() {
  const globalScope = globalThis;
  if (globalScope.__wpStyleRuntime) {
    return globalScope.__wpStyleRuntime;
  }
  globalScope.__wpStyleRuntime = {
    documents: /* @__PURE__ */ new Map(),
    styles: /* @__PURE__ */ new Map(),
    injectedStyles: /* @__PURE__ */ new WeakMap()
  };
  if (typeof document !== "undefined") {
    registerDocument4(document);
  }
  return globalScope.__wpStyleRuntime;
}
function documentContainsStyleHash4(targetDocument, hash) {
  if (!targetDocument.head) {
    return false;
  }
  for (const style of targetDocument.head.querySelectorAll(
    `style[${STYLE_HASH_ATTRIBUTE4}]`
  )) {
    if (style.getAttribute(STYLE_HASH_ATTRIBUTE4) === hash) {
      return true;
    }
  }
  return false;
}
function injectStyle4(targetDocument, hash, css) {
  if (!targetDocument.head) {
    return;
  }
  const runtime = getRuntime4();
  let injectedStyles = runtime.injectedStyles.get(targetDocument);
  if (!injectedStyles) {
    injectedStyles = /* @__PURE__ */ new Set();
    runtime.injectedStyles.set(targetDocument, injectedStyles);
  }
  if (injectedStyles.has(hash)) {
    return;
  }
  if (documentContainsStyleHash4(targetDocument, hash)) {
    injectedStyles.add(hash);
    return;
  }
  const style = targetDocument.createElement("style");
  style.setAttribute(STYLE_HASH_ATTRIBUTE4, hash);
  style.appendChild(targetDocument.createTextNode(css));
  targetDocument.head.appendChild(style);
  injectedStyles.add(hash);
}
function registerDocument4(targetDocument) {
  const runtime = getRuntime4();
  runtime.documents.set(
    targetDocument,
    (runtime.documents.get(targetDocument) ?? 0) + 1
  );
  for (const [hash, css] of runtime.styles) {
    injectStyle4(targetDocument, hash, css);
  }
  return () => {
    const count = runtime.documents.get(targetDocument);
    if (count === void 0) {
      return;
    }
    if (count <= 1) {
      runtime.documents.delete(targetDocument);
      return;
    }
    runtime.documents.set(targetDocument, count - 1);
  };
}
function registerStyle4(hash, css) {
  const runtime = getRuntime4();
  runtime.styles.set(hash, css);
  for (const targetDocument of runtime.documents.keys()) {
    injectStyle4(targetDocument, hash, css);
  }
}
if (typeof process === "undefined" || true) {
  registerStyle4("72ef022400", ".bfb5a2dd8cceebd3__list{--focus-ring-size:calc(var(--wpds-border-width-focus, var(--wp-admin-border-width-focus, 2px))*2);list-style:none;margin:calc(var(--focus-ring-size)*-1);overflow-x:auto;padding:var(--focus-ring-size);scroll-padding:var(--focus-ring-size)}.a4759b4cb2c8bd92__li{flex-shrink:0}._07da506d3f2d9afe__item{align-items:center;color:var(--wpds-color-foreground-interactive-neutral-weak,#707070);display:flex;font-weight:var(--wpds-typography-font-weight-default,400);min-block-size:44px;min-inline-size:44px;text-decoration:none}._07da506d3f2d9afe__item:hover,._07da506d3f2d9afe__item[aria-current=page]{color:var(--wpds-color-foreground-interactive-neutral-weak-active,#1e1e1e)}._07da506d3f2d9afe__item[aria-current=page]{font-weight:var(--wpds-typography-font-weight-emphasis,600)}");
}
var style_default4 = { "list": "bfb5a2dd8cceebd3__list", "li": "a4759b4cb2c8bd92__li", "item": "_07da506d3f2d9afe__item" };
var Navigation = ({
  items,
  currentHref,
  ariaLabel = (0, import_i18n2.__)("Sections"),
  linkComponent,
  className
}) => {
  if (!items.length) {
    return null;
  }
  const LinkComponent = linkComponent ?? "a";
  if (true) {
    const invalidItem = items.find(
      (item) => typeof item.href !== "string"
    );
    if (invalidItem) {
      throw new Error(
        `Navigation: item "${invalidItem.label}" is missing an \`href\` prop.`
      );
    }
    const duplicate = items.find(
      (item, index) => items.findIndex((other) => other.href === item.href) !== index
    );
    if (duplicate) {
      throw new Error(
        `Navigation: duplicate \`href\` "${duplicate.href}". Each item must have a unique \`href\` so a single item receives \`aria-current="page"\`.`
      );
    }
  }
  return /* @__PURE__ */ (0, import_jsx_runtime3.jsx)("nav", { "aria-label": ariaLabel, className, children: /* @__PURE__ */ (0, import_jsx_runtime3.jsx)(
    Stack,
    {
      render: /* @__PURE__ */ (0, import_jsx_runtime3.jsx)("ul", { role: "list" }),
      direction: "row",
      align: "center",
      gap: "md",
      className: style_default4.list,
      children: items.map((item) => /* @__PURE__ */ (0, import_jsx_runtime3.jsx)("li", { className: style_default4.li, children: /* @__PURE__ */ (0, import_jsx_runtime3.jsx)(
        Text,
        {
          variant: "body-md",
          className: style_default4.item,
          render: /* @__PURE__ */ (0, import_jsx_runtime3.jsx)(
            Link,
            {
              variant: "unstyled",
              "aria-current": item.href === currentHref ? "page" : void 0,
              render: /* @__PURE__ */ (0, import_jsx_runtime3.jsx)(LinkComponent, { href: item.href })
            }
          ),
          children: item.label
        }
      ) }, item.href))
    }
  ) });
};
var navigation_default = Navigation;

// node_modules/@wordpress/admin-ui/build-module/page/sidebar-toggle-slot.mjs
var import_components = __toESM(require_components(), 1);
var { Fill: SidebarToggleFill, Slot: SidebarToggleSlot } = (0, import_components.createSlotFill)("SidebarToggle");

// node_modules/@wordpress/admin-ui/build-module/page/header.mjs
var import_jsx_runtime4 = __toESM(require_jsx_runtime(), 1);
var STYLE_HASH_ATTRIBUTE5 = "data-wp-hash";
function getRuntime5() {
  const globalScope = globalThis;
  if (globalScope.__wpStyleRuntime) {
    return globalScope.__wpStyleRuntime;
  }
  globalScope.__wpStyleRuntime = {
    documents: /* @__PURE__ */ new Map(),
    styles: /* @__PURE__ */ new Map(),
    injectedStyles: /* @__PURE__ */ new WeakMap()
  };
  if (typeof document !== "undefined") {
    registerDocument5(document);
  }
  return globalScope.__wpStyleRuntime;
}
function documentContainsStyleHash5(targetDocument, hash) {
  if (!targetDocument.head) {
    return false;
  }
  for (const style of targetDocument.head.querySelectorAll(
    `style[${STYLE_HASH_ATTRIBUTE5}]`
  )) {
    if (style.getAttribute(STYLE_HASH_ATTRIBUTE5) === hash) {
      return true;
    }
  }
  return false;
}
function injectStyle5(targetDocument, hash, css) {
  if (!targetDocument.head) {
    return;
  }
  const runtime = getRuntime5();
  let injectedStyles = runtime.injectedStyles.get(targetDocument);
  if (!injectedStyles) {
    injectedStyles = /* @__PURE__ */ new Set();
    runtime.injectedStyles.set(targetDocument, injectedStyles);
  }
  if (injectedStyles.has(hash)) {
    return;
  }
  if (documentContainsStyleHash5(targetDocument, hash)) {
    injectedStyles.add(hash);
    return;
  }
  const style = targetDocument.createElement("style");
  style.setAttribute(STYLE_HASH_ATTRIBUTE5, hash);
  style.appendChild(targetDocument.createTextNode(css));
  targetDocument.head.appendChild(style);
  injectedStyles.add(hash);
}
function registerDocument5(targetDocument) {
  const runtime = getRuntime5();
  runtime.documents.set(
    targetDocument,
    (runtime.documents.get(targetDocument) ?? 0) + 1
  );
  for (const [hash, css] of runtime.styles) {
    injectStyle5(targetDocument, hash, css);
  }
  return () => {
    const count = runtime.documents.get(targetDocument);
    if (count === void 0) {
      return;
    }
    if (count <= 1) {
      runtime.documents.delete(targetDocument);
      return;
    }
    runtime.documents.set(targetDocument, count - 1);
  };
}
function registerStyle5(hash, css) {
  const runtime = getRuntime5();
  runtime.styles.set(hash, css);
  for (const targetDocument of runtime.documents.keys()) {
    injectStyle5(targetDocument, hash, css);
  }
}
if (typeof process === "undefined" || true) {
  registerStyle5("1f3750277d", "._956b6df0898efed0__page{text-wrap:pretty;background-color:var(--wpds-color-background-surface-neutral,#fcfcfc);color:var(--wpds-color-foreground-content-neutral,#1e1e1e);display:flex;flex-flow:column;height:100%;position:relative;z-index:1}._0625b55e82a0d93d__header{background:var(--wpds-color-background-surface-neutral-strong,#fff);border-block-end:var(--wpds-border-width-xs,1px) solid var(--wpds-color-stroke-surface-neutral-weak,#f0f0f0);inset-block-start:0;padding:var(--wpds-dimension-padding-lg,16px) var(--wpds-dimension-padding-2xl,24px);position:sticky;z-index:1}.a43c44d5ae28b2e8__header-content{min-height:var(--wpds-dimension-size-md,32px)}.b7cb5b9daf3a3b25__header-actions{flex-shrink:0}._8bcd33103b451f30__header-lockup{min-width:0}._8113be94e7caf73c__header-title{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}._9a776c7f70996f61__header-visual{display:grid;flex-shrink:0;grid-template-columns:1fr;grid-template-rows:1fr;height:var(--wpds-dimension-size-sm,24px);width:var(--wpds-dimension-size-sm,24px);>*{grid-column:1/-1;grid-row:1/-1;max-height:100%;max-width:100%}}.d5e0920cd15d35bc__sidebar-toggle-slot:empty{display:none}._60fea2f6bf5319cd__header-subtitle{color:var(--wpds-color-foreground-content-neutral-weak,#707070);padding-block-end:var(--wpds-dimension-padding-xs,4px)}._0625b55e82a0d93d__header._4b0f17e503d11619__has-navigation,._0625b55e82a0d93d__header._4b0f17e503d11619__has-navigation ._60fea2f6bf5319cd__header-subtitle{padding-block-end:0}._673c99dcbfb58211__header-navigation{margin-block-start:var(--wpds-dimension-gap-md,12px)}.be5e57d029ec4036__content{display:flex;flex-direction:column;flex-grow:1;overflow:auto;&._128806d0b26e3a50__has-padding{padding:var(--wpds-dimension-padding-lg,16px) var(--wpds-dimension-padding-2xl,24px)}}");
}
var style_default5 = { "page": "_956b6df0898efed0__page", "header": "_0625b55e82a0d93d__header", "header-content": "a43c44d5ae28b2e8__header-content", "header-actions": "b7cb5b9daf3a3b25__header-actions", "header-lockup": "_8bcd33103b451f30__header-lockup", "header-title": "_8113be94e7caf73c__header-title", "header-visual": "_9a776c7f70996f61__header-visual", "sidebar-toggle-slot": "d5e0920cd15d35bc__sidebar-toggle-slot", "header-subtitle": "_60fea2f6bf5319cd__header-subtitle", "has-navigation": "_4b0f17e503d11619__has-navigation", "header-navigation": "_673c99dcbfb58211__header-navigation", "content": "be5e57d029ec4036__content", "has-padding": "_128806d0b26e3a50__has-padding" };
function Header({
  headingLevel = 1,
  breadcrumbs,
  badges,
  visual,
  title,
  subTitle,
  actions,
  navigation,
  components,
  showSidebarToggle = true
}) {
  const HeadingTag = `h${headingLevel}`;
  const hasNavigation = !!navigation?.items?.length;
  return /* @__PURE__ */ (0, import_jsx_runtime4.jsxs)(
    Stack,
    {
      direction: "column",
      className: clsx_default(
        style_default5.header,
        hasNavigation && style_default5["has-navigation"]
      ),
      children: [
        /* @__PURE__ */ (0, import_jsx_runtime4.jsxs)(
          Stack,
          {
            className: style_default5["header-content"],
            direction: "row",
            gap: "sm",
            justify: "space-between",
            children: [
              /* @__PURE__ */ (0, import_jsx_runtime4.jsxs)(
                Stack,
                {
                  direction: "row",
                  gap: "sm",
                  align: "center",
                  justify: "start",
                  className: style_default5["header-lockup"],
                  children: [
                    showSidebarToggle && /* @__PURE__ */ (0, import_jsx_runtime4.jsx)(
                      SidebarToggleSlot,
                      {
                        bubblesVirtually: true,
                        className: style_default5["sidebar-toggle-slot"]
                      }
                    ),
                    visual && /* @__PURE__ */ (0, import_jsx_runtime4.jsx)(
                      "div",
                      {
                        className: style_default5["header-visual"],
                        "aria-hidden": "true",
                        children: visual
                      }
                    ),
                    title && /* @__PURE__ */ (0, import_jsx_runtime4.jsx)(
                      Text,
                      {
                        className: style_default5["header-title"],
                        render: /* @__PURE__ */ (0, import_jsx_runtime4.jsx)(HeadingTag, {}),
                        variant: "heading-lg",
                        children: title
                      }
                    ),
                    breadcrumbs,
                    badges
                  ]
                }
              ),
              actions && /* @__PURE__ */ (0, import_jsx_runtime4.jsx)(
                Stack,
                {
                  align: "center",
                  className: style_default5["header-actions"],
                  direction: "row",
                  gap: "sm",
                  children: actions
                }
              )
            ]
          }
        ),
        subTitle && /* @__PURE__ */ (0, import_jsx_runtime4.jsx)(
          Text,
          {
            render: /* @__PURE__ */ (0, import_jsx_runtime4.jsx)("p", {}),
            variant: "body-md",
            className: style_default5["header-subtitle"],
            children: subTitle
          }
        ),
        hasNavigation && /* @__PURE__ */ (0, import_jsx_runtime4.jsx)(
          navigation_default,
          {
            ...navigation,
            linkComponent: components?.link,
            className: style_default5["header-navigation"]
          }
        )
      ]
    }
  );
}

// node_modules/@wordpress/admin-ui/build-module/page/index.mjs
var import_jsx_runtime5 = __toESM(require_jsx_runtime(), 1);
var STYLE_HASH_ATTRIBUTE6 = "data-wp-hash";
function getRuntime6() {
  const globalScope = globalThis;
  if (globalScope.__wpStyleRuntime) {
    return globalScope.__wpStyleRuntime;
  }
  globalScope.__wpStyleRuntime = {
    documents: /* @__PURE__ */ new Map(),
    styles: /* @__PURE__ */ new Map(),
    injectedStyles: /* @__PURE__ */ new WeakMap()
  };
  if (typeof document !== "undefined") {
    registerDocument6(document);
  }
  return globalScope.__wpStyleRuntime;
}
function documentContainsStyleHash6(targetDocument, hash) {
  if (!targetDocument.head) {
    return false;
  }
  for (const style of targetDocument.head.querySelectorAll(
    `style[${STYLE_HASH_ATTRIBUTE6}]`
  )) {
    if (style.getAttribute(STYLE_HASH_ATTRIBUTE6) === hash) {
      return true;
    }
  }
  return false;
}
function injectStyle6(targetDocument, hash, css) {
  if (!targetDocument.head) {
    return;
  }
  const runtime = getRuntime6();
  let injectedStyles = runtime.injectedStyles.get(targetDocument);
  if (!injectedStyles) {
    injectedStyles = /* @__PURE__ */ new Set();
    runtime.injectedStyles.set(targetDocument, injectedStyles);
  }
  if (injectedStyles.has(hash)) {
    return;
  }
  if (documentContainsStyleHash6(targetDocument, hash)) {
    injectedStyles.add(hash);
    return;
  }
  const style = targetDocument.createElement("style");
  style.setAttribute(STYLE_HASH_ATTRIBUTE6, hash);
  style.appendChild(targetDocument.createTextNode(css));
  targetDocument.head.appendChild(style);
  injectedStyles.add(hash);
}
function registerDocument6(targetDocument) {
  const runtime = getRuntime6();
  runtime.documents.set(
    targetDocument,
    (runtime.documents.get(targetDocument) ?? 0) + 1
  );
  for (const [hash, css] of runtime.styles) {
    injectStyle6(targetDocument, hash, css);
  }
  return () => {
    const count = runtime.documents.get(targetDocument);
    if (count === void 0) {
      return;
    }
    if (count <= 1) {
      runtime.documents.delete(targetDocument);
      return;
    }
    runtime.documents.set(targetDocument, count - 1);
  };
}
function registerStyle6(hash, css) {
  const runtime = getRuntime6();
  runtime.styles.set(hash, css);
  for (const targetDocument of runtime.documents.keys()) {
    injectStyle6(targetDocument, hash, css);
  }
}
if (typeof process === "undefined" || true) {
  registerStyle6("1f3750277d", "._956b6df0898efed0__page{text-wrap:pretty;background-color:var(--wpds-color-background-surface-neutral,#fcfcfc);color:var(--wpds-color-foreground-content-neutral,#1e1e1e);display:flex;flex-flow:column;height:100%;position:relative;z-index:1}._0625b55e82a0d93d__header{background:var(--wpds-color-background-surface-neutral-strong,#fff);border-block-end:var(--wpds-border-width-xs,1px) solid var(--wpds-color-stroke-surface-neutral-weak,#f0f0f0);inset-block-start:0;padding:var(--wpds-dimension-padding-lg,16px) var(--wpds-dimension-padding-2xl,24px);position:sticky;z-index:1}.a43c44d5ae28b2e8__header-content{min-height:var(--wpds-dimension-size-md,32px)}.b7cb5b9daf3a3b25__header-actions{flex-shrink:0}._8bcd33103b451f30__header-lockup{min-width:0}._8113be94e7caf73c__header-title{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}._9a776c7f70996f61__header-visual{display:grid;flex-shrink:0;grid-template-columns:1fr;grid-template-rows:1fr;height:var(--wpds-dimension-size-sm,24px);width:var(--wpds-dimension-size-sm,24px);>*{grid-column:1/-1;grid-row:1/-1;max-height:100%;max-width:100%}}.d5e0920cd15d35bc__sidebar-toggle-slot:empty{display:none}._60fea2f6bf5319cd__header-subtitle{color:var(--wpds-color-foreground-content-neutral-weak,#707070);padding-block-end:var(--wpds-dimension-padding-xs,4px)}._0625b55e82a0d93d__header._4b0f17e503d11619__has-navigation,._0625b55e82a0d93d__header._4b0f17e503d11619__has-navigation ._60fea2f6bf5319cd__header-subtitle{padding-block-end:0}._673c99dcbfb58211__header-navigation{margin-block-start:var(--wpds-dimension-gap-md,12px)}.be5e57d029ec4036__content{display:flex;flex-direction:column;flex-grow:1;overflow:auto;&._128806d0b26e3a50__has-padding{padding:var(--wpds-dimension-padding-lg,16px) var(--wpds-dimension-padding-2xl,24px)}}");
}
var style_default6 = { "page": "_956b6df0898efed0__page", "header": "_0625b55e82a0d93d__header", "header-content": "a43c44d5ae28b2e8__header-content", "header-actions": "b7cb5b9daf3a3b25__header-actions", "header-lockup": "_8bcd33103b451f30__header-lockup", "header-title": "_8113be94e7caf73c__header-title", "header-visual": "_9a776c7f70996f61__header-visual", "sidebar-toggle-slot": "d5e0920cd15d35bc__sidebar-toggle-slot", "header-subtitle": "_60fea2f6bf5319cd__header-subtitle", "has-navigation": "_4b0f17e503d11619__has-navigation", "header-navigation": "_673c99dcbfb58211__header-navigation", "content": "be5e57d029ec4036__content", "has-padding": "_128806d0b26e3a50__has-padding" };
function Page({
  headingLevel,
  breadcrumbs,
  badges,
  visual,
  title,
  subTitle,
  children,
  className,
  actions,
  navigation,
  components,
  ariaLabel,
  hasPadding = false,
  showSidebarToggle = true
}) {
  const classes = clsx_default(style_default6.page, className);
  const effectiveAriaLabel = ariaLabel ?? (typeof title === "string" ? title : "");
  return /* @__PURE__ */ (0, import_jsx_runtime5.jsxs)(navigable_region_default, { className: classes, ariaLabel: effectiveAriaLabel, children: [
    (title || breadcrumbs || badges || actions || visual || !!navigation?.items?.length) && /* @__PURE__ */ (0, import_jsx_runtime5.jsx)(
      Header,
      {
        headingLevel,
        breadcrumbs,
        badges,
        visual,
        title,
        subTitle,
        actions,
        navigation,
        components,
        showSidebarToggle
      }
    ),
    hasPadding ? /* @__PURE__ */ (0, import_jsx_runtime5.jsx)(
      "div",
      {
        className: clsx_default(
          style_default6.content,
          style_default6["has-padding"]
        ),
        children
      }
    ) : children
  ] });
}
Page.SidebarToggleFill = SidebarToggleFill;
var page_default = Page;

// ui/MonitoringPage.jsx
var import_i18n3 = __toESM(require_i18n());
import { Link as Link2 } from "@wordpress/route";

// ui/style.css
if (typeof document !== "undefined" && (typeof process === "undefined" || true) && !document.head.querySelector("style[data-wp-hash='a32b4a9be7']")) {
  const style = document.createElement("style");
  style.setAttribute("data-wp-hash", "a32b4a9be7");
  style.appendChild(document.createTextNode(".toplevel_page_wppack-monitoring #wpcontent{padding-left:0}.toplevel_page_wppack-monitoring #wpbody-content{padding-bottom:0}.toplevel_page_wppack-monitoring #wpfooter{display:none}.toplevel_page_wppack-monitoring{--wp-admin-theme-color:#3858e9;--wp-admin-theme-color--rgb:56,88,233;--wp-admin-theme-color-darker-10:#2145e6;--wp-admin-theme-color-darker-10--rgb:33,69,230;--wp-admin-theme-color-darker-20:#183ad6;--wp-admin-theme-color-darker-20--rgb:24,58,214;--wp-components-color-accent:#3858e9;--wp-components-color-accent-darker-10:#2145e6;--wp-components-color-accent-darker-20:#183ad6}.admin-ui-page{min-height:calc(100vh - 32px)}.wpp-monitoring-dashboard .components-notice,.wpp-monitoring-tabs{margin-bottom:16px}.wpp-monitoring-toolbar{align-items:center;display:flex;justify-content:space-between;margin-bottom:20px}.wpp-monitoring-toolbar-right{align-items:center;display:flex;gap:8px}.wpp-monitoring-last-updated{color:#757575;font-size:12px}.wpp-monitoring-content{transition:opacity .2s}.wpp-monitoring-content.is-refreshing{opacity:.5;pointer-events:none}.wpp-monitoring-loading{display:flex;justify-content:center;padding:48px}.wpp-monitoring-provider{margin-bottom:16px}.wpp-monitoring-provider .components-card-body{overflow:hidden;padding:0!important}.wpp-monitoring-provider-header{flex:1}.wpp-monitoring-provider-title{font-size:14px;font-weight:600}.wpp-monitoring-provider-subtitle{color:#757575;font-size:12px;margin-top:2px}.wpp-monitoring-badge{background:#f0f0f0;border:1px solid #ccc;border-radius:3px;color:#757575;font-size:11px;font-weight:500;padding:2px 8px;white-space:nowrap}.wpp-monitoring-metrics-grid{display:grid;gap:0;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));margin-bottom:-1px;margin-right:-1px}.wpp-monitoring-card{background:#fff;border-bottom:1px solid #e0e0e0;border-right:1px solid #e0e0e0;display:flex;flex-direction:column;gap:2px;padding:16px}.wpp-monitoring-card--error{background:#fef7f7}.wpp-monitoring-card-label{color:#757575;font-size:11px;font-weight:600;letter-spacing:.3px;text-transform:uppercase}.wpp-monitoring-card-value{color:#1d2327;font-size:24px;font-weight:600;line-height:1.2}.wpp-monitoring-card-meta{color:#949494;font-size:11px;margin-top:2px}.wpp-monitoring-card-desc{color:#757575;font-size:11px;line-height:1.4;margin-top:4px}.wpp-monitoring-card-unit{font-size:14px;font-weight:400}.wpp-monitoring-card-value--muted{color:#757575;font-weight:300}.wpp-monitoring-card-error{color:#d63638;font-size:11px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.wpp-monitoring-sparkline{color:#3858e9;display:block;margin-top:4px;width:100%}.wpp-monitoring-settings .dataviews-wrapper{margin-left:-24px;margin-right:-24px}.dataviews-filters__container,.dataviews__view-actions{padding-left:24px;padding-right:24px}.dataviews-view-table tr th:first-child{padding-left:16px!important}.dataviews-view-table tr td:first-child{padding-left:24px!important}.dataviews-view-table tr td:last-child,.dataviews-view-table tr th:last-child{padding-right:24px!important}.wpp-monitoring-settings .components-notice{margin-bottom:16px}.wpp-monitoring-settings-header{display:flex;gap:8px;justify-content:flex-end;margin-bottom:12px}.wpp-monitoring-metrics-list{margin-top:24px}.wpp-monitoring-metrics-list h3{font-size:13px;font-weight:600;margin-bottom:8px}.wpp-monitoring-metrics-list .wpp-monitoring-modal-table{margin-top:8px}.wpp-monitoring-metrics-list td.wpp-monitoring-table-desc{max-width:240px;word-break:break-word}.wpp-monitoring-source-badge{align-items:center;color:#757575;display:inline-flex;gap:2px}.wpp-monitoring-source-badge svg{fill:currentColor}.wpp-monitoring-modal-table{border:none;border-collapse:collapse;margin-left:-32px;margin-right:-32px;width:calc(100% + 64px)}.wpp-monitoring-modal-table th{border-bottom:1px solid #f0f0f0;color:#1e1e1e;font-size:11px;font-weight:500;letter-spacing:.5px;padding:8px 12px;text-align:left;text-transform:uppercase}.wpp-monitoring-modal-table td{border-bottom:1px solid #f0f0f0;color:#757575;font-size:13px;padding:12px}.wpp-monitoring-modal-table tr td:first-child,.wpp-monitoring-modal-table tr th:first-child{padding-left:32px}.wpp-monitoring-modal-table tr td:last-child,.wpp-monitoring-modal-table tr th:last-child{padding-right:32px}.wpp-monitoring-modal-table tbody tr:last-child td,.wpp-monitoring-modal-table tbody tr:last-child th{border-bottom:none}.wpp-monitoring-modal-table tbody tr:hover{background:#f6f7f7}.wpp-monitoring-modal-table.wpp-monitoring-detail-table th{width:160px}.wpp-monitoring-readonly-notice{margin-bottom:16px}.wpp-monitoring-modal-actions{border-top:1px solid #e0e0e0;display:flex;gap:8px;margin-top:24px;padding-top:16px}.wpp-monitoring-iam-note{color:#757575;font-size:12px}.wpp-monitoring-iam-block{margin-top:12px;position:relative}.wpp-monitoring-iam-code{background:#f0f0f0;border-radius:4px;font-family:monospace;font-size:12px;margin:0;overflow-x:auto;padding:12px;white-space:pre}.wpp-monitoring-iam-copy{height:24px!important;min-width:24px!important;padding:0!important;position:absolute;right:6px;top:6px}.wpp-monitoring-iam-copy svg{height:16px;width:16px}.wpp-monitoring-dataform-wrap .components-base-control__label{text-transform:none}.wpp-monitoring-dataform-wrap .components-input-control__input{height:32px!important;min-height:32px!important}.wpp-monitoring-dataform-wrap .components-input-control__backdrop{border:1px solid #949494!important;border-radius:2px!important}.wpp-monitoring-dataform-wrap .components-input-control__container{min-height:32px!important}.wpp-monitoring-dataform-wrap .components-input-control__container select{height:32px!important;min-height:32px!important;padding:0 26px 0 8px!important}.wpp-monitoring-dataform-wrap .components-combobox-control__suggestions-container .components-flex{height:32px!important;min-height:32px!important}.wpp-monitoring-dataform-wrap .components-text-control__input:disabled{border-color:rgba(0,0,0,.1)}.wpp-monitoring-cf-steps{margin:12px 0;padding-left:20px}.wpp-monitoring-cf-steps li{line-height:1.6;margin-bottom:8px}.wpp-monitoring-add-form .wpp-monitoring-dataform-wrap{margin-top:16px}.wpp-monitoring-card--clickable{cursor:pointer;transition:background-color .15s}.wpp-monitoring-card--clickable:hover{background-color:rgba(0,0,0,.02)}.wpp-monitoring-detail-modal .components-modal__content{padding:24px}.wpp-monitoring-detail-modal .components-modal__header{padding:24px 24px 0}.wpp-monitoring-detail-period{margin-bottom:16px}.wpp-monitoring-detail-body{transition:opacity .2s}.wpp-monitoring-detail-body.is-refreshing{opacity:.5;pointer-events:none}.wpp-monitoring-detail-desc{color:#757575;font-size:13px;margin:8px 0 0}.wpp-monitoring-detail-error{background:#fcf0f1;border-radius:4px;color:#d63638;padding:16px}.wpp-monitoring-detail-chart{margin-bottom:24px;position:relative}.wpp-monitoring-detail-chart svg{height:auto;max-height:300px;width:100%}.wpp-monitoring-detail-chart-empty{color:#757575;padding:48px;text-align:center}.wpp-monitoring-detail-tooltip{background:#1e1e1e;border-radius:4px;color:#fff;font-size:12px;padding:4px 8px;pointer-events:none;position:absolute;top:0;transform:translateX(-50%);white-space:nowrap;z-index:10}.wpp-monitoring-detail-tooltip-time{color:#a0a0a0;font-size:11px}.wpp-monitoring-detail-stats{display:flex;flex-wrap:wrap;gap:16px;margin-bottom:16px}.wpp-monitoring-stat-box{background:#f9f9f9;border:1px solid #e0e0e0;border-radius:4px;flex:1;min-width:100px;padding:12px;text-align:center}.wpp-monitoring-stat-label{color:#757575;font-size:11px;margin-bottom:4px;text-transform:uppercase}.wpp-monitoring-stat-value{font-size:16px;font-weight:600}.wpp-monitoring-detail-meta{color:#757575;display:flex;flex-wrap:wrap;font-size:12px;gap:16px}"));
  document.head.appendChild(style);
}

// ui/MonitoringPage.jsx
function RouterLink({ href, ...props }) {
  return /* @__PURE__ */ React.createElement(Link2, { to: href, ...props });
}
function MonitoringPage({ current, children }) {
  return /* @__PURE__ */ React.createElement(
    page_default,
    {
      title: (0, import_i18n3.__)("Infrastructure Monitoring", "wppack-monitoring"),
      hasPadding: true,
      navigation: {
        items: [
          { label: (0, import_i18n3.__)("Dashboard", "wppack-monitoring"), href: "/" },
          { label: (0, import_i18n3.__)("Settings", "wppack-monitoring"), href: "/settings" }
        ],
        currentHref: current
      },
      components: { link: RouterLink }
    },
    children
  );
}

// ui/pages/DashboardPage.jsx
var import_element7 = __toESM(require_element());
var import_components5 = __toESM(require_components());
var import_i18n8 = __toESM(require_i18n());
var import_api_fetch2 = __toESM(require_api_fetch());

// ui/components/ProviderSection.jsx
var import_components2 = __toESM(require_components());
var import_i18n5 = __toESM(require_i18n());

// ui/components/MetricCard.jsx
var import_i18n4 = __toESM(require_i18n());

// ui/components/Sparkline.jsx
function Sparkline({ datapoints, height = 32 }) {
  if (!datapoints || datapoints.length < 2) {
    return null;
  }
  const viewWidth = 200;
  const values = datapoints.map((d) => d.value);
  const min = Math.min(...values);
  const max = Math.max(...values);
  const range = max - min || 1;
  const points = values.map((v, i) => {
    const x = i / (values.length - 1) * viewWidth;
    const y = height - (v - min) / range * (height - 4) - 2;
    return `${x},${y}`;
  }).join(" ");
  return /* @__PURE__ */ React.createElement(
    "svg",
    {
      className: "wpp-monitoring-sparkline",
      height,
      viewBox: `0 0 ${viewWidth} ${height}`,
      preserveAspectRatio: "none"
    },
    /* @__PURE__ */ React.createElement(
      "polyline",
      {
        fill: "none",
        stroke: "currentColor",
        strokeWidth: "1.5",
        points
      }
    )
  );
}

// ui/components/MetricCard.jsx
function MetricCard({ metric, result, onSelect }) {
  const { stat, unit } = metric;
  const label = (0, import_i18n4.__)(metric.label, "wppack-monitoring");
  const description = metric.description ? (0, import_i18n4.__)(metric.description, "wppack-monitoring") : "";
  const error = result?.error;
  const datapoints = result?.datapoints || [];
  const handleClick = () => onSelect && onSelect(metric, result);
  const handleKeyDown = (e) => {
    if ((e.key === "Enter" || e.key === " ") && onSelect) {
      e.preventDefault();
      onSelect(metric, result);
    }
  };
  const clickableClass = onSelect ? " wpp-monitoring-card--clickable" : "";
  const clickableProps = onSelect ? { role: "button", tabIndex: 0, onClick: handleClick, onKeyDown: handleKeyDown } : {};
  if (error) {
    return /* @__PURE__ */ React.createElement("div", { className: `wpp-monitoring-card wpp-monitoring-card--error${clickableClass}`, ...clickableProps }, /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-card-label" }, label), /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-card-value wpp-monitoring-card-value--muted" }, "\u2014"), /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-card-error" }, error));
  }
  const displayValue = (() => {
    if (datapoints.length === 0) {
      return null;
    }
    if (stat === "Sum") {
      return datapoints.reduce((acc, dp) => acc + dp.value, 0);
    }
    return datapoints[datapoints.length - 1].value;
  })();
  const formatValue = (val) => {
    if (val === null) {
      return "\u2014";
    }
    const u = (text) => /* @__PURE__ */ React.createElement("span", { className: "wpp-monitoring-card-unit" }, text);
    if (unit === "Percent") {
      return /* @__PURE__ */ React.createElement(React.Fragment, null, val.toFixed(1), u("%"));
    }
    if (unit === "Bytes") {
      if (val >= 1099511627776) {
        return /* @__PURE__ */ React.createElement(React.Fragment, null, (val / 1099511627776).toFixed(1), " ", u("TB"));
      }
      if (val >= 1073741824) {
        return /* @__PURE__ */ React.createElement(React.Fragment, null, (val / 1073741824).toFixed(1), " ", u("GB"));
      }
      if (val >= 1048576) {
        return /* @__PURE__ */ React.createElement(React.Fragment, null, (val / 1048576).toFixed(1), " ", u("MB"));
      }
      if (val >= 1024) {
        return /* @__PURE__ */ React.createElement(React.Fragment, null, (val / 1024).toFixed(1), " ", u("KB"));
      }
      return /* @__PURE__ */ React.createElement(React.Fragment, null, val.toFixed(0), " ", u("B"));
    }
    if (unit === "Milliseconds") {
      return /* @__PURE__ */ React.createElement(React.Fragment, null, val.toFixed(0), " ", u("ms"));
    }
    if (val >= 1e6) {
      return /* @__PURE__ */ React.createElement(React.Fragment, null, (val / 1e6).toFixed(1), " ", u("M"));
    }
    if (val >= 1e3) {
      return /* @__PURE__ */ React.createElement(React.Fragment, null, (val / 1e3).toFixed(1), " ", u("K"));
    }
    return val.toFixed(0);
  };
  return /* @__PURE__ */ React.createElement("div", { className: `wpp-monitoring-card${clickableClass}`, ...clickableProps }, /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-card-label" }, label), /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-card-value" }, formatValue(displayValue)), datapoints.length > 1 && /* @__PURE__ */ React.createElement(Sparkline, { datapoints }), /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-card-meta" }, stat, " \xB7 ", unit), description && /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-card-desc" }, description));
}

// ui/components/ProviderSection.jsx
function ProviderSection({ provider, results, onSelectMetric }) {
  const dimensions = provider.metrics.length > 0 ? Object.entries(provider.metrics[0].dimensions || {}).map(([k, v]) => `${k}: ${v}`).join(" \xB7 ") : "";
  const subtitle = [provider.settings?.region, dimensions].filter(Boolean).join(" \xB7 ");
  const resultMap = {};
  results.forEach((r2) => {
    resultMap[r2.sourceId] = r2;
  });
  return /* @__PURE__ */ React.createElement(import_components2.Card, { className: "wpp-monitoring-provider", size: "small" }, /* @__PURE__ */ React.createElement(import_components2.CardHeader, null, /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-provider-header" }, /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-provider-title" }, provider.label), subtitle && /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-provider-subtitle" }, subtitle)), provider.locked && /* @__PURE__ */ React.createElement("span", { className: "wpp-monitoring-badge" }, (0, import_i18n5.__)("Plugin", "wppack-monitoring"))), /* @__PURE__ */ React.createElement(import_components2.CardBody, null, /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-metrics-grid" }, provider.metrics.map((metric) => /* @__PURE__ */ React.createElement(
    MetricCard,
    {
      key: metric.id,
      metric,
      result: resultMap[metric.id],
      onSelect: onSelectMetric
    }
  )))));
}

// ui/components/PeriodSelector.jsx
var import_components3 = __toESM(require_components());
var PERIODS = [
  { value: 1, label: "1h" },
  { value: 3, label: "3h" },
  { value: 6, label: "6h" },
  { value: 12, label: "12h" },
  { value: 24, label: "1d" },
  { value: 72, label: "3d" },
  { value: 168, label: "7d" }
];
function PeriodSelector({ value, onChange }) {
  return /* @__PURE__ */ React.createElement(import_components3.ButtonGroup, null, PERIODS.map((p) => /* @__PURE__ */ React.createElement(
    import_components3.Button,
    {
      key: p.value,
      variant: value === p.value ? "primary" : "secondary",
      onClick: () => onChange(p.value),
      size: "compact"
    },
    p.label
  )));
}

// ui/components/MetricDetailModal.jsx
var import_element6 = __toESM(require_element());
var import_components4 = __toESM(require_components());
var import_i18n7 = __toESM(require_i18n());
var import_api_fetch = __toESM(require_api_fetch());

// ui/components/DetailChart.jsx
var import_element5 = __toESM(require_element());
var import_i18n6 = __toESM(require_i18n());
var CHART_WIDTH = 700;
var CHART_HEIGHT = 250;
var PADDING = { top: 10, right: 20, bottom: 30, left: 60 };
function DetailChart({ datapoints, unit }) {
  const [hover, setHover] = (0, import_element5.useState)(null);
  const svgRef = (0, import_element5.useRef)(null);
  if (!datapoints || datapoints.length < 2) {
    return /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-detail-chart-empty" }, (0, import_i18n6.__)("Not enough data points.", "wppack-monitoring"));
  }
  const plotW = CHART_WIDTH - PADDING.left - PADDING.right;
  const plotH = CHART_HEIGHT - PADDING.top - PADDING.bottom;
  const values = datapoints.map((dp) => dp.value);
  const min = 0;
  const max = Math.max(...values);
  const range = max - min || 1;
  const timestamps = datapoints.map((dp) => new Date(dp.timestamp).getTime());
  const tMin = timestamps[0];
  const tMax = timestamps[timestamps.length - 1];
  const tRange = tMax - tMin || 1;
  const toX = (t) => PADDING.left + (t - tMin) / tRange * plotW;
  const toY = (v) => PADDING.top + plotH - (v - min) / range * plotH;
  const points = datapoints.map(
    (dp, i) => `${toX(timestamps[i])},${toY(dp.value)}`
  ).join(" ");
  const yTicks = Array.from({ length: 5 }, (_, i) => {
    const v = min + range * i / 4;
    return { y: toY(v), label: formatAxisValue(v, unit) };
  });
  const xTicks = computeTimeTicks(tMin, tMax, plotW);
  const handleMouseMove = (e) => {
    const svg = svgRef.current;
    if (!svg) return;
    const rect = svg.getBoundingClientRect();
    const mouseX = (e.clientX - rect.left) / rect.width * CHART_WIDTH;
    const relX = mouseX - PADDING.left;
    if (relX < 0 || relX > plotW) {
      setHover(null);
      return;
    }
    const mouseT = tMin + relX / plotW * tRange;
    let nearest = 0;
    let nearestDist = Infinity;
    for (let i = 0; i < timestamps.length; i++) {
      const dist = Math.abs(timestamps[i] - mouseT);
      if (dist < nearestDist) {
        nearestDist = dist;
        nearest = i;
      }
    }
    const dp = datapoints[nearest];
    if (dp) {
      setHover({ x: toX(timestamps[nearest]), y: toY(dp.value), dp, idx: nearest });
    }
  };
  return /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-detail-chart" }, /* @__PURE__ */ React.createElement(
    "svg",
    {
      ref: svgRef,
      viewBox: `0 0 ${CHART_WIDTH} ${CHART_HEIGHT}`,
      preserveAspectRatio: "xMidYMid meet",
      onMouseMove: handleMouseMove,
      onMouseLeave: () => setHover(null)
    },
    yTicks.map((t, i) => /* @__PURE__ */ React.createElement("line", { key: `g${i}`, x1: PADDING.left, y1: t.y, x2: CHART_WIDTH - PADDING.right, y2: t.y, stroke: "#e0e0e0", strokeWidth: "0.5" })),
    yTicks.map((t, i) => /* @__PURE__ */ React.createElement("text", { key: `y${i}`, x: PADDING.left - 8, y: t.y + 4, textAnchor: "end", fontSize: "10", fill: "#757575" }, t.label)),
    xTicks.map((t, i) => /* @__PURE__ */ React.createElement("g", { key: `x${i}` }, /* @__PURE__ */ React.createElement("line", { x1: toX(t.time), y1: PADDING.top, x2: toX(t.time), y2: PADDING.top + plotH, stroke: "#f0f0f0", strokeWidth: "0.5" }), /* @__PURE__ */ React.createElement("text", { x: toX(t.time), y: CHART_HEIGHT - 6, textAnchor: "middle", fontSize: "10", fill: "#757575" }, t.label))),
    /* @__PURE__ */ React.createElement(
      "polyline",
      {
        points,
        fill: "none",
        stroke: "#3858e9",
        strokeWidth: "2"
      }
    ),
    hover && /* @__PURE__ */ React.createElement(React.Fragment, null, /* @__PURE__ */ React.createElement("circle", { cx: hover.x, cy: hover.y, r: "4", fill: "#3858e9" }), /* @__PURE__ */ React.createElement("line", { x1: hover.x, y1: PADDING.top, x2: hover.x, y2: PADDING.top + plotH, stroke: "#3858e9", strokeWidth: "0.5", strokeDasharray: "4" }))
  ), hover && /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-detail-tooltip", style: { left: `${hover.x / CHART_WIDTH * 100}%` } }, /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-detail-tooltip-time" }, formatDateTime(hover.dp.timestamp)), /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-detail-tooltip-value" }, formatDisplayValue(hover.dp.value, unit))));
}
function computeTimeTicks(tMin, tMax) {
  const rangeMs = tMax - tMin;
  const rangeHours = rangeMs / (3600 * 1e3);
  let intervalMs;
  let formatFn;
  if (rangeHours <= 2) {
    intervalMs = 15 * 60 * 1e3;
    formatFn = (d) => d.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
  } else if (rangeHours <= 6) {
    intervalMs = 60 * 60 * 1e3;
    formatFn = (d) => d.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
  } else if (rangeHours <= 24) {
    intervalMs = 3 * 60 * 60 * 1e3;
    formatFn = (d) => d.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
  } else if (rangeHours <= 72) {
    intervalMs = 6 * 60 * 60 * 1e3;
    formatFn = (d) => {
      const h = d.getHours();
      return h === 0 ? d.toLocaleDateString([], { month: "short", day: "numeric" }) : d.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
    };
  } else {
    intervalMs = 24 * 60 * 60 * 1e3;
    formatFn = (d) => d.toLocaleDateString([], { month: "short", day: "numeric" });
  }
  const intervalHours = intervalMs / (3600 * 1e3);
  const d0 = new Date(tMin);
  d0.setMinutes(0, 0, 0);
  const curHour = d0.getHours();
  const nextHour = Math.ceil(curHour / intervalHours) * intervalHours;
  if (nextHour > curHour || d0.getTime() < tMin) {
    d0.setHours(nextHour);
  }
  if (d0.getTime() <= tMin) {
    d0.setTime(d0.getTime() + intervalMs);
  }
  const first = d0.getTime();
  const ticks = [];
  for (let t = first; t <= tMax; t += intervalMs) {
    ticks.push({ time: t, label: formatFn(new Date(t)) });
  }
  return ticks;
}
function formatAxisValue(value, unit) {
  if (unit === "Percent") return value.toFixed(1) + "%";
  if (unit === "Bytes") {
    if (value >= 1073741824) return (value / 1073741824).toFixed(1) + "G";
    if (value >= 1048576) return (value / 1048576).toFixed(1) + "M";
    if (value >= 1024) return (value / 1024).toFixed(0) + "K";
    return value.toFixed(0);
  }
  if (unit === "Milliseconds") return value.toFixed(0) + "ms";
  if (unit === "Seconds") return value.toFixed(3) + "s";
  if (value >= 1e6) return (value / 1e6).toFixed(1) + "M";
  if (value >= 1e3) return (value / 1e3).toFixed(1) + "K";
  return value.toFixed(1);
}
function formatDisplayValue(value, unit) {
  if (unit === "Percent") return value.toFixed(2) + "%";
  if (unit === "Bytes") {
    if (value >= 1099511627776) return (value / 1099511627776).toFixed(2) + " TB";
    if (value >= 1073741824) return (value / 1073741824).toFixed(2) + " GB";
    if (value >= 1048576) return (value / 1048576).toFixed(2) + " MB";
    if (value >= 1024) return (value / 1024).toFixed(2) + " KB";
    return value.toFixed(0) + " B";
  }
  if (unit === "Milliseconds") return value.toFixed(2) + " ms";
  if (unit === "Seconds") return value.toFixed(4) + " s";
  return value.toLocaleString(void 0, { maximumFractionDigits: 2 });
}
function formatDateTime(ts) {
  const d = new Date(ts);
  return d.toLocaleString([], { month: "short", day: "numeric", hour: "2-digit", minute: "2-digit" });
}

// ui/components/MetricDetailModal.jsx
var PERIODS2 = [
  { label: "1h", value: 1 },
  { label: "3h", value: 3 },
  { label: "6h", value: 6 },
  { label: "12h", value: 12 },
  { label: "1d", value: 24 },
  { label: "3d", value: 72 },
  { label: "7d", value: 168 }
];
function MetricDetailModal({ metric, result, initialPeriod, onClose }) {
  const label = (0, import_i18n7.__)(metric.label, "wppack-monitoring");
  const description = metric.description ? (0, import_i18n7.__)(metric.description, "wppack-monitoring") : "";
  const [period, setPeriod] = (0, import_element6.useState)(initialPeriod || 3);
  const [currentResult, setCurrentResult] = (0, import_element6.useState)(result);
  const [fetching, setFetching] = (0, import_element6.useState)(false);
  (0, import_element6.useEffect)(() => {
    if (period === initialPeriod) {
      setCurrentResult(result);
      return;
    }
    setFetching(true);
    (0, import_api_fetch.default)({
      path: `wppack/v1/monitoring/metrics?period=${period}`
    }).then((data) => {
      const matched = (data.results || []).find(
        (r2) => r2.sourceId === metric.id
      );
      if (matched) {
        setCurrentResult(matched);
      }
    }).finally(() => setFetching(false));
  }, [period]);
  const datapoints = currentResult?.datapoints || [];
  const error = currentResult?.error;
  const stats = computeStats(datapoints);
  return /* @__PURE__ */ React.createElement(
    import_components4.Modal,
    {
      title: label,
      onRequestClose: onClose,
      size: "large",
      className: "wpp-monitoring-detail-modal"
    },
    /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-detail-period" }, /* @__PURE__ */ React.createElement(import_components4.ButtonGroup, null, PERIODS2.map((p) => /* @__PURE__ */ React.createElement(
      import_components4.Button,
      {
        key: p.value,
        variant: period === p.value ? "primary" : "secondary",
        size: "small",
        onClick: () => setPeriod(p.value)
      },
      p.label
    )))),
    error ? /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-detail-error" }, error) : /* @__PURE__ */ React.createElement("div", { className: fetching ? "wpp-monitoring-detail-body is-refreshing" : "wpp-monitoring-detail-body" }, /* @__PURE__ */ React.createElement(DetailChart, { datapoints, unit: metric.unit }), /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-detail-stats" }, /* @__PURE__ */ React.createElement(StatBox, { label: (0, import_i18n7.__)("Latest", "wppack-monitoring"), value: stats.latest, unit: metric.unit }), /* @__PURE__ */ React.createElement(StatBox, { label: (0, import_i18n7.__)("Average", "wppack-monitoring"), value: stats.avg, unit: metric.unit }), /* @__PURE__ */ React.createElement(StatBox, { label: (0, import_i18n7.__)("Min", "wppack-monitoring"), value: stats.min, unit: metric.unit }), /* @__PURE__ */ React.createElement(StatBox, { label: (0, import_i18n7.__)("Max", "wppack-monitoring"), value: stats.max, unit: metric.unit }), /* @__PURE__ */ React.createElement(StatBox, { label: (0, import_i18n7.__)("Data Points", "wppack-monitoring"), value: stats.count })), /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-detail-meta" }, /* @__PURE__ */ React.createElement("span", null, (0, import_i18n7.__)("Stat", "wppack-monitoring"), ": ", metric.stat), /* @__PURE__ */ React.createElement("span", null, (0, import_i18n7.__)("Unit", "wppack-monitoring"), ": ", metric.unit), metric.namespace && /* @__PURE__ */ React.createElement("span", null, (0, import_i18n7.__)("Namespace", "wppack-monitoring"), ": ", metric.namespace), metric.metricName && /* @__PURE__ */ React.createElement("span", null, (0, import_i18n7.__)("Metric", "wppack-monitoring"), ": ", metric.metricName)), description && /* @__PURE__ */ React.createElement("p", { className: "wpp-monitoring-detail-desc" }, description))
  );
}
function StatBox({ label, value, unit }) {
  const formatted = unit ? formatStatValue(value, unit) : String(value);
  return /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-stat-box" }, /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-stat-label" }, label), /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-stat-value" }, formatted));
}
function formatStatValue(value, unit) {
  if (value === null || value === void 0) return "\u2014";
  if (unit === "Percent") return value.toFixed(2) + "%";
  if (unit === "Bytes") {
    if (value >= 1099511627776) return (value / 1099511627776).toFixed(2) + " TB";
    if (value >= 1073741824) return (value / 1073741824).toFixed(2) + " GB";
    if (value >= 1048576) return (value / 1048576).toFixed(2) + " MB";
    if (value >= 1024) return (value / 1024).toFixed(2) + " KB";
    return value.toFixed(0) + " B";
  }
  if (unit === "Milliseconds") return value.toFixed(2) + " ms";
  if (unit === "Seconds") return value.toFixed(4) + " s";
  return value.toLocaleString(void 0, { maximumFractionDigits: 2 });
}
function computeStats(datapoints) {
  if (!datapoints || datapoints.length === 0) {
    return { latest: null, avg: null, min: null, max: null, count: 0 };
  }
  const values = datapoints.map((dp) => dp.value);
  const sum = values.reduce((a, b) => a + b, 0);
  return {
    latest: values[values.length - 1],
    avg: sum / values.length,
    min: Math.min(...values),
    max: Math.max(...values),
    count: datapoints.length
  };
}

// ui/pages/DashboardPage.jsx
function DashboardPage() {
  const [data, setData] = (0, import_element7.useState)(null);
  const [period, setPeriodState] = (0, import_element7.useState)(() => {
    const saved = localStorage.getItem("wppack_monitoring_period");
    return saved ? Number(saved) : 3;
  });
  const setPeriod = (v) => {
    setPeriodState(v);
    localStorage.setItem("wppack_monitoring_period", String(v));
  };
  const [loading, setLoading] = (0, import_element7.useState)(true);
  const [refreshing, setRefreshing] = (0, import_element7.useState)(false);
  const [error, setError] = (0, import_element7.useState)(null);
  const [selectedMetric, setSelectedMetric] = (0, import_element7.useState)(null);
  const isInitial = (0, import_element7.useRef)(true);
  const fetchMetrics = (0, import_element7.useCallback)(
    async (force = false) => {
      try {
        if (isInitial.current) {
          setLoading(true);
        } else {
          setRefreshing(true);
        }
        const path = force ? `wppack/v1/monitoring/refresh?period=${period}` : `wppack/v1/monitoring/metrics?period=${period}`;
        const method = force ? "POST" : "GET";
        const result = await (0, import_api_fetch2.default)({ path, method });
        setData(result);
        setError(null);
      } catch (err) {
        setError(err.message || (0, import_i18n8.__)("Failed to fetch metrics", "wppack-monitoring"));
      } finally {
        setLoading(false);
        setRefreshing(false);
        isInitial.current = false;
      }
    },
    [period]
  );
  (0, import_element7.useEffect)(() => {
    fetchMetrics();
  }, [fetchMetrics]);
  const resultsByProvider = {};
  if (data?.results) {
    data.results.forEach((r2) => {
      if (!resultsByProvider[r2.group]) {
        resultsByProvider[r2.group] = [];
      }
      resultsByProvider[r2.group].push(r2);
    });
  }
  if (loading) {
    return /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-loading" }, /* @__PURE__ */ React.createElement(import_components5.Spinner, null));
  }
  return /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-dashboard" }, /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-toolbar" }, /* @__PURE__ */ React.createElement(PeriodSelector, { value: period, onChange: setPeriod }), /* @__PURE__ */ React.createElement("div", { className: "wpp-monitoring-toolbar-right" }, data?.results?.[0]?.fetchedAt && /* @__PURE__ */ React.createElement("span", { className: "wpp-monitoring-last-updated" }, (0, import_i18n8.__)("Last updated:", "wppack-monitoring"), " ", new Date(data.results[0].fetchedAt).toLocaleString([], { year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit" })), /* @__PURE__ */ React.createElement(
    import_components5.Button,
    {
      variant: "secondary",
      isBusy: refreshing,
      onClick: () => fetchMetrics(true),
      disabled: refreshing,
      size: "compact"
    },
    refreshing ? (0, import_i18n8.__)("Refreshing\u2026", "wppack-monitoring") : (0, import_i18n8.__)("Refresh", "wppack-monitoring")
  ))), error && /* @__PURE__ */ React.createElement(import_components5.Notice, { status: "error", isDismissible: false }, error), data?.providers?.length === 0 && /* @__PURE__ */ React.createElement(import_components5.Notice, { status: "warning", isDismissible: false }, (0, import_i18n8.__)("No monitoring providers configured. Go to Settings to add one.", "wppack-monitoring")), /* @__PURE__ */ React.createElement("div", { className: refreshing ? "wpp-monitoring-content is-refreshing" : "wpp-monitoring-content" }, data?.providers?.map((provider) => /* @__PURE__ */ React.createElement(
    ProviderSection,
    {
      key: provider.id,
      provider,
      results: resultsByProvider[provider.id] || [],
      onSelectMetric: (metric, result) => setSelectedMetric({ metric, result })
    }
  ))), selectedMetric && /* @__PURE__ */ React.createElement(
    MetricDetailModal,
    {
      metric: selectedMetric.metric,
      result: selectedMetric.result,
      initialPeriod: period,
      onClose: () => setSelectedMetric(null)
    }
  ));
}

// routes/dashboard/stage.jsx
var stage = () => /* @__PURE__ */ React.createElement(MonitoringPage, { current: "/" }, /* @__PURE__ */ React.createElement(DashboardPage, null));
export {
  stage
};
