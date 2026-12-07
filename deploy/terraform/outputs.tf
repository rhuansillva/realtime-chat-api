output "cluster_name" {
  value = module.eks.cluster_name
}

output "kubeconfig_command" {
  value = "aws eks update-kubeconfig --region ${var.region} --name ${module.eks.cluster_name}"
}

output "db_host" {
  description = "DB_HOST (primário, escrita)"
  value       = aws_db_instance.primary.address
}

output "db_read_host" {
  description = "DB_READ_HOST (réplica, leitura)"
  value       = aws_db_instance.replica.address
}

output "redis_url" {
  description = "REDIS_URL"
  value       = "tls://:${random_password.redis.result}@${aws_elasticache_replication_group.redis.primary_endpoint_address}:6379"
  sensitive   = true
}

output "rabbitmq_host" {
  description = "RABBITMQ_HOST (porta 5671, TLS)"
  value       = replace(replace(aws_mq_broker.rabbitmq.instances[0].endpoints[0], "amqps://", ""), ":5671", "")
}

output "db_password" {
  value     = random_password.db.result
  sensitive = true
}

output "rabbitmq_password" {
  value     = random_password.mq.result
  sensitive = true
}
