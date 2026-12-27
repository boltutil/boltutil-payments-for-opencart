# BoltUtil Payments for OpenCart — USDT / USDC 稳定币支付插件

[English](README.md) · [简体中文](README.zh-CN.md) · [Telegram 开发者社区](https://t.me/boltutil_developers)

![BoltUtil OpenCart 加密货币支付插件](marketplace/assets/banner-710x380-wordpress-style.png)

BoltUtil 为 OpenCart 商户提供免费开源的非托管稳定币支付插件。客户自主选择币种和网络，跳转至 BoltUtil 托管收银台进行钱包连接支付或扫码/手动转账，资金直达商户配置的钱包。链上付款确认后，通过签名回调和 API 二次查验更新 OpenCart 原生订单。

**1.0.0 正式版本**：已在 OpenCart 4.1.0.4 / PHP 8.3 私有测试环境完成一笔真实 ERC20 1 USDT 付款、成功回调及原生订单入账验证。返回页面问题已修复并验证真实已付款订单；上线前请完成自己店铺的完整测试。

[下载 1.0.0](https://github.com/boltutil/boltutil-payments-for-opencart/releases/tag/v1.0.0) · [OpenCart 商城](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=52652) · [开发文档](https://boltutil.com/developer-docs) · [费用](https://boltutil.com/pricing)

## 产品特点

- 非托管：不需要向插件提供钱包私钥或助记词，直接收款至商户钱包。
- 六条网络、11 种币种/网络组合；买家在创建支付前自主选择。
- 支持钱包快捷支付、扫码及手动转账，实际可用方式由钱包和网关确定。
- 签名 webhook、独立支付查询、金额和网络核验及原生订单记录。
- 统一品牌 UI、四步接入指南、USDT/USDC 分组、自动生成回调地址及付款成功页。
- 插件 GPL-3.0 免费开源；BoltUtil 服务费用与链上费用另计。

## 功能截图

![安装配置指引](marketplace/screenshots/01-setup-guide.jpg)

![商户凭据配置，隐私信息已省略](marketplace/screenshots/02-connection-settings.jpg)

![USDT / USDC 网络配置](marketplace/screenshots/03-payment-networks.jpg)

<p align="center">
<img src="marketplace/screenshots/05-hosted-checkout-wallet.jpg" width="47%" alt="钱包快捷支付演示">
<img src="marketplace/screenshots/06-hosted-checkout-manual.jpg" width="47%" alt="手动转账演示">
</p>

收银台图片为演示数据，请勿扫码付款。下图为实际开发环境已付款订单的确认页面，不包含私有支付链接。

<p align="center"><img src="marketplace/screenshots/payment-confirmed.jpg" width="62%" alt="实际 ERC20 USDT 支付确认"></p>

## 支持网络

| 网络 | USDT | USDC |
| --- | --- | --- |
| TRON (TRC20) | 支持 | 不支持 |
| Ethereum (ERC20) | 支持 | 原生 USDC |
| BNB Smart Chain (BEP20) | 支持 | Binance-Peg USDC |
| Polygon PoS | 支持 | 原生 USDC |
| Solana | 支持 | 原生 USDC |
| Base | Bridged USDT | 原生 USDC |

## 安装、配置和测试

1. 下载发布包，解压获得原名 `boltutil.ocmod.zip`（不要使用 GitHub 自动生成的源码 ZIP）。备份测试店铺及数据库。
2. 在 OpenCart 管理后台 Extensions → Installer 上传并安装，再到 Extensions → Extensions → Payments 中安装 BoltUtil Payments、进入配置。
3. 注册 BoltUtil，创建 LIVE API Key、配置收款钱包和签名回调密钥。复制插件自动生成的 HTTPS 回调地址至 BoltUtil 商户设置，例如：
   ```text
   https://shop.example.com/index.php?route=extension/boltutil/payment/boltutil.webhook
   ```
4. 启用所需路线，选择不会触发履约的待付款状态及正确的已付款状态（Processing 或 Complete），启用网关并保存。
5. 创建一笔 USD 测试订单，选择币种和链，支付，核对链上确认、回调结果、原生订单历史和返回页面。

创建支付后会锁定已选路线；如需切换，请等待原尝试过期并确认真实支付状态后再开始，避免重复付款。插件只在已核实的支付状态下入账，返回页面本身不会改变订单付款状态。

## 兼容性及安全

已验证 OpenCart 4.1.0.4 / PHP 8.3，默认店铺及 USD 结算。其他版本尚未完成验收；不支持 OpenCart 3.x、多店铺、自动扣款订阅、自动退款或其他币种结算。凭据加密存储，请妥善备份私有 `boltutil-master.key`；勿公开真实密钥、回调私密信息或收银台链接。更多技术细节和部署限制请阅读 [英文文档](README.md)、[验收清单](docs/ACCEPTANCE.md) 和 [安全说明](SECURITY.md)。

## 联系我们

[官网](https://boltutil.com/) · [Telegram 开发者社区](https://t.me/boltutil_developers) · [support@boltutil.com](mailto:support@boltutil.com)
