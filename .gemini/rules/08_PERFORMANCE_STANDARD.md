# ⚡ Performance Standard: PageSpeed & Otimização

> Diretrizes para manter PageSpeed alto e experiência instantânea.

---

## 1. Gestão de CSS (Bundling)
Nunca carregue múltiplos arquivos CSS individuais no head.
- **Regra**: Use `App\Core\Controller::bundleCSS()`.
- **Invalidação**: Bundle reconstruído se arquivos mudarem ou `SYSTEM_VERSION` alterar.

---

## 2. Otimização de Assets
- **Critical CSS/Fonts**: Use `preload` para evitar FOIT/FCP alto.
- **Scripts**: Use `defer` para bibliotecas não críticas (Lucide, SweetAlert).
- **Imagens**: Conversão automática para WebP e remoção de originais.

---

## 3. Versionamento Estático
- **Regra de Ouro**: Use SEMPRE a constante `SYSTEM_VERSION`.
- **Proibição**: Proibido `time()` ou `rand()` para versionamento em produção.
- **Helper**: Use `\App\Core\Controller::asset($path)`.

---

## 4. KPIs Target
1. **LCP**: < 2.5s
2. **FID**: < 100ms
3. **CLS**: < 0.1
4. **Blocking**: Máximo 2 arquivos CSS no head.

---
*Assinado: System-Core Performance Team*
