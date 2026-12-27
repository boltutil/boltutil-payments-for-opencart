# OpenCart 插件开发与上架
目标：OpenCart 4.1.0.4（4.x 首发），免费开源 USDT/USDC 收银台，6 链 11 路线。后续根据实际用户规模适配 3.0.5.x，不能仅修改版本号就声称兼容。
参考官方开发文档 https://docs.opencart.com/developer-guide/extensions 、源码 https://github.com/opencart/opencart/tree/4.1.0.4/upload/extension/opencart 、发布 https://github.com/opencart/opencart/releases/tag/4.1.0.4 。
1. 独立目录、MVC-L、原生 Payment Extension，OCMOD ZIP 但不修改核心文件。
2. 复用 BoltUtil 已有 HTTP 签名、支付 ID、确切金额及 webhook 校验；商户选择可用网络，买家下单时自由选择其中一个。初版默认商店 USD、完整单笔订单。
3. 原生 admin 配置页：品牌深蓝头图、四步接入、密钥/路线、回调地址、状态映射、最近记录、帮助入口。凭据于数据库中加密存储，独立服务器 key 文件需备份。无外部 JS。
4. 只有签名 webhook + 商户 API 二次确认 COMPLETED 可触发原生 addHistory；处理重复调用、超时、金额差异、过期、商家修改订单、跨店、欺诈拦截。不得绕过 OpenCart 原生库存、风控或订单履约逻辑。
5. PHP 8.2/8.3 离线验收；最终在隔离 OpenCart 4.1.0.4 环境中测试安装/卸载、UI、订单、全部路线、访客/注册客户、回调、真实小额支付（用户本人授权付款）、重复入账、异常金额及日志。完成后提交 GitHub 开源项目、英文文档实际截图、Marketplace 免费扩展（卖家资格、上架规则需实地确认）。
