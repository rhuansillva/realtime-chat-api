variable "name" {
  description = "Prefixo dos recursos"
  type        = string
  default     = "realtime-chat"
}

variable "environment" {
  type    = string
  default = "production"
}

variable "region" {
  type    = string
  default = "us-east-1"
}

variable "vpc_cidr" {
  type    = string
  default = "10.0.0.0/16"
}

variable "kubernetes_version" {
  type    = string
  default = "1.33"
}

variable "node_instance_types" {
  type    = list(string)
  default = ["m6i.large"]
}

variable "db_instance_class" {
  type    = string
  default = "db.m6g.large"
}

variable "db_engine_version" {
  type    = string
  default = "17"
}

variable "redis_node_type" {
  type    = string
  default = "cache.m6g.large"
}

variable "mq_instance_type" {
  type    = string
  default = "mq.m5.large"
}

variable "mq_engine_version" {
  description = "Versão do RabbitMQ no Amazon MQ (quorum queues suportadas a partir da 3.13)"
  type        = string
  default     = "3.13"
}
